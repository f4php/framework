<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ErrorException;
use RuntimeException;
use Throwable;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use F4\Config;
use F4\SessionRuntime;
use F4\SessionRuntimeLevel;
use F4\Core\Exception\SessionRuntimeException;
use F4\Core\Route;
use F4\Core\Router;
use F4\Core\SessionHandler;

use F4\Tests\Core\MockRequest;
use F4\Tests\Core\MockResponse;

/**
 * Session switching through the Router with real PHP sessions. A failed switch affects only its
 * own scope: the router's exception handlers receive it with the app session restored.
 */
final class SessionSwitchingTest extends TestCase
{
    use ResetsSessionRuntime;

    protected function setUp(): void
    {
        $this->resetSessionRuntime();
        $savePath = sys_get_temp_dir() . '/f4-session-test-' . uniqid();
        mkdir($savePath);
        ini_set('session.save_path', $savePath);
        ini_set('session.use_strict_mode', '0');
        $_COOKIE = [Config::SESSION_COOKIE_NAME => 'appsessionid1', 'X' => 'xsessionid1'];
    }
    protected function tearDown(): void
    {
        $this->resetSessionRuntime();
    }
    private function startAppSession(?SessionHandler $app = null): SessionHandler
    {
        $app ??= new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $app->set('a', 1);
        return $app;
    }
    private function routeWriting(SessionHandler $route): Router
    {
        $router = new Router();
        $router->addRoute(Route::get('/test', function () use ($route): string {
            $route->set('secret', 'route data');
            return 'ran';
        })->setSessionHandler($route));
        return $router;
    }
    /**
     * Routes the request and returns what the router's exception handler saw.
     */
    private function invokeAndHandle(Router $router): array
    {
        $seen = null;
        $router->on(Throwable::class, function (Throwable $exception) use (&$seen): string {
            $seen = [
                'exception' => $exception,
                'handler' => self::getCurrentSessionHandler(),
                'name' => session_name(),
                'status' => session_status(),
                'session' => $_SESSION,
            ];
            return 'handled';
        });
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $this->assertSame('handled', $router->invokeMatchingRoutes($request, $response));
        $this->assertNotNull($seen, 'the router handled the failure');
        return $seen;
    }
    private function assertSessionFailure(array $seen, string $message, ?string $cause): void
    {
        $this->assertInstanceOf(SessionRuntimeException::class, $seen['exception']);
        $this->assertSame($message, $seen['exception']->getMessage());
        $this->assertSame($cause, $seen['exception']->getPrevious()?->getMessage());
    }
    private function assertAppSessionRestored(array $seen, SessionHandler $app): void
    {
        $this->assertSame($app, $seen['handler']);
        $this->assertSame(Config::SESSION_COOKIE_NAME, $seen['name']);
        $this->assertSame(PHP_SESSION_ACTIVE, $seen['status']);
        $this->assertSame(['a' => 1], $seen['session'], 'the app data is back, and no route data leaked into it');
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
    }

    public static function commitFailures(): array
    {
        return [
            'commit returns false' => ['false'],
            'commit throws' => ['throw'],
        ];
    }
    #[RunInSeparateProcess]
    #[DataProvider('commitFailures')]
    public function testAFailedRouteSaveDropsTheRouteSessionAndRestoresTheAppSession(string $failCommit): void
    {
        $app = $this->startAppSession();
        $route = new FailingCommitSessionHandler(name: 'X');
        $route->failCommit = $failCommit;

        $seen = $this->invokeAndHandle($this->routeWriting($route));

        $this->assertSessionFailure($seen, 'Failed to save the session', $failCommit === 'throw' ? 'commit failed' : null);
        $this->assertAppSessionRestored($seen, $app);
    }
    #[RunInSeparateProcess]
    public function testAStoreThatFailsToCloseDoesNotHideTheOriginalError(): void
    {
        $app = $this->startAppSession();
        $route = new FailingCommitSessionHandler(storage: new ThrowingCloseStorage(), name: 'X');
        $route->failCommit = 'throw';

        $seen = $this->invokeAndHandle($this->routeWriting($route));

        $this->assertSessionFailure($seen, 'Failed to save the session', 'commit failed');
        $this->assertAppSessionRestored($seen, $app);
    }
    #[RunInSeparateProcess]
    public function testAFalseStorageWriteIsReportedWhenF4TurnsTheWarningIntoAnError(): void
    {
        // PHP reports a failed write only as a warning; F4's error handler turns it into an exception
        set_error_handler(fn(int $errno, string $errstr) => throw new ErrorException($errstr, 0, $errno));
        $app = $this->startAppSession();
        $storage = new class () extends RecordingStorage {
            public function write(string $id, string $data): bool
            {
                return false;
            }
        };

        $seen = $this->invokeAndHandle($this->routeWriting(new SessionHandler(storage: $storage, name: 'X')));

        $this->assertSessionFailure($seen, 'Failed to save the session', $seen['exception']->getPrevious()?->getMessage());
        $this->assertInstanceOf(ErrorException::class, $seen['exception']->getPrevious());
        $this->assertAppSessionRestored($seen, $app);
        $this->assertSame([], $storage->data);
    }
    #[RunInSeparateProcess]
    public function testAFailedAppReopenDoesNotExposeRouteDataToExceptionHandlers(): void
    {
        // An app handler whose start() throws once the route is done, before PHP opens the session
        $app = new class () extends SessionHandler {
            public int $starts = 0;
            public function start(): bool
            {
                if (++$this->starts > 1) {
                    throw new RuntimeException('App store unavailable');
                }
                return parent::start();
            }
        };
        $this->startAppSession($app);

        $seen = $this->invokeAndHandle($this->routeWriting(new SessionHandler(name: 'X')));

        $this->assertSessionFailure($seen, 'Failed to start the session', 'App store unavailable');
        $this->assertSame($app, $seen['handler'], 'the app level stays selected');
        $this->assertSame(PHP_SESSION_NONE, $seen['status'], 'the app session stays closed');
        $this->assertSame([], $seen['session'], 'the route data is gone');
    }
    #[RunInSeparateProcess]
    /**
     * When PHP cannot destroy the old session, session_regenerate_id() closes the session without
     * saving it. The failure is an ordinary error that the route can handle; its unsaved changes are lost.
     */
    public function testAFailedRegenerationIsAnOrdinaryError(): void
    {
        $app = $this->startAppSession();
        $storage = new class () extends RecordingStorage {
            public function destroy(string $id): bool
            {
                return false;
            }
        };
        $route = new SessionHandler(storage: $storage, name: 'X');
        $seen = null;
        $router = new Router();
        $router->addRoute(Route::get('/test', function () use ($route): string {
            $route->set('b', 2);
            $route->regenerate(true);
            return 'ran';
        })->setSessionHandler($route)->on(RuntimeException::class, function (RuntimeException $exception) use ($route, &$seen): string {
            $seen = [$exception::class, $exception->getMessage(), $route->started];
            return 'handled by the route';
        }));
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
            $response = new MockResponse();
            $result = $router->invokeMatchingRoutes($request, $response);
        } finally {
            restore_error_handler();
        }

        $this->assertSame('handled by the route', $result);
        $this->assertSame([RuntimeException::class, 'Failed to regenerate the session ID', false], $seen, 'PHP has closed the route session');
        $this->assertArrayNotHasKey('xsessionid1', $storage->data, 'PHP closed it without saving');
        $this->assertSame($app, self::getCurrentSessionHandler());
        $this->assertSame(1, $app->get('a'), 'the app session is restored when the route scope ends');
    }
}
