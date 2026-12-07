<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ArrayObject;
use Throwable;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use F4\SessionRuntime;
use F4\SessionRuntimeLevel;
use F4\Core\Exception\SessionRuntimeException;
use F4\Core\NullSessionHandler;
use F4\Core\Route;
use F4\Core\RouteGroup;
use F4\Core\Router;
use F4\Core\RequestInterface;
use F4\Core\ResponseInterface;

use F4\Tests\Core\MockRequest;
use F4\Tests\Core\MockResponse;
use F4\Tests\TestException;

/**
 * Router and RouteGroup orchestrate SessionRuntime levels. Recording handlers log start() and
 * commit() without touching PHP's session, so the switching order can be checked exactly.
 */
final class SessionRoutingTest extends TestCase
{
    use ResetsSessionRuntime;

    protected ArrayObject $log;
    protected RecordingSessionHandler $app;

    protected function setUp(): void
    {
        $this->resetSessionRuntime();
        $this->log = new ArrayObject();
        $this->app = new RecordingSessionHandler('app', $this->log);
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, $this->app);
        SessionRuntime::startSession(SessionRuntimeLevel::APP);
        $this->log->exchangeArray([]);
    }
    protected function tearDown(): void
    {
        $this->resetSessionRuntime();
    }
    protected function invoke(Router $router): mixed
    {
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        return $router->invokeMatchingRoutes(request: $request, response: $response);
    }
    protected function assertBackToApp(): void
    {
        $this->assertSame($this->app, self::getCurrentSessionHandler());
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE_GROUP));
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
    }

    public function testNoHandlersLeaveTheAppSessionAlone(): void
    {
        $router = new Router();
        $router->addRoute('GET /test', fn() => self::getCurrentSessionHandler());
        $this->assertSame($this->app, $this->invoke($router));
        $this->assertSame([], $this->log->getArrayCopy());
    }
    public function testRouteHandlerOnlyOpensARouteSession(): void
    {
        $route = new RecordingSessionHandler('route', $this->log);
        $router = new Router();
        $router->addRoute(Route::get('/test', fn() => [
            self::getCurrentSessionHandler(),
            SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE_GROUP),
            SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE),
        ])->setSessionHandler($route));
        $this->assertSame([$route, null, $route], $this->invoke($router));
        $this->assertSame(['app.commit', 'route.start', 'route.commit', 'app.start'], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
    public static function hierarchyModes(): array
    {
        return ['flat' => [false], 'hierarchical' => [true]];
    }

    #[DataProvider('hierarchyModes')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRouteWithoutAnOverrideInheritsTheGroupSession(bool $hierarchy): void
    {
        define('F4_TEST_SESSION_HANDLERS_HIERARCHY', $hierarchy);
        $group = new RecordingSessionHandler('group', $this->log);
        $router = new Router();
        $router->addRouteGroup(RouteGroup::withRoutes(
            Route::get('/test', fn() => [SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE_GROUP), self::getCurrentSessionHandler()])
        )->setSessionHandler($group));
        $this->assertSame([$group, $group], $this->invoke($router));
        $this->assertSame(['app.commit', 'group.start', 'group.commit', 'app.start'], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
    public function testMostSpecificHandlerWinsAndTheMiddleOneIsSkipped(): void
    {
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new RecordingSessionHandler('route', $this->log);
        $seenByGroupMiddleware = null;
        $router = new Router();
        $router->addRouteGroup(
            RouteGroup::withRoutes(Route::get('/test', fn() => self::getCurrentSessionHandler())->setSessionHandler($route))
                ->setSessionHandler($group)
                ->before(function (RequestInterface $request, ResponseInterface $response) use (&$seenByGroupMiddleware): void {
                    $seenByGroupMiddleware = self::getCurrentSessionHandler();
                })
        );
        $this->assertSame($route, $this->invoke($router));
        $this->assertSame($this->app, $seenByGroupMiddleware, 'group middleware inherits the app session');
        $this->assertSame(['app.commit', 'route.start', 'route.commit', 'app.start'], $this->log->getArrayCopy(), 'the group handler is never started');
        $this->assertBackToApp();
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHierarchyAppliesEachLevelInTurn(): void
    {
        define('F4_TEST_SESSION_HANDLERS_HIERARCHY', true);
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new RecordingSessionHandler('route', $this->log);
        $seenByGroupMiddleware = null;
        $seenAfterRoute = null;
        $router = new Router();
        $router->addRouteGroup(
            RouteGroup::withRoutes(Route::get('/test', fn() => self::getCurrentSessionHandler())->setSessionHandler($route))
                ->setSessionHandler($group)
                ->before(function (RequestInterface $request, ResponseInterface $response) use (&$seenByGroupMiddleware): void {
                    $seenByGroupMiddleware = self::getCurrentSessionHandler();
                })
                ->after(function (ResponseInterface $response, RequestInterface $request) use (&$seenAfterRoute): void {
                    $seenAfterRoute = self::getCurrentSessionHandler();
                })
        );
        $this->assertSame($route, $this->invoke($router));
        $this->assertSame($group, $seenByGroupMiddleware);
        $this->assertSame($group, $seenAfterRoute, 'the group session is back after the route');
        $this->assertSame([
            'app.commit', 'group.start',
            'group.commit', 'route.start',
            'route.commit', 'group.start',
            'group.commit', 'app.start',
        ], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
    public function testExceptionsRestoreTheAppSessionBeforeRouterHandlers(): void
    {
        $route = new RecordingSessionHandler('route', $this->log);
        $seenByExceptionHandler = null;
        $router = new Router();
        $router->addRoute(Route::get('/test', fn() => throw new TestException())->setSessionHandler($route));
        $router->on(TestException::class, function () use (&$seenByExceptionHandler): string {
            $seenByExceptionHandler = self::getCurrentSessionHandler();
            return 'handled';
        });
        $this->assertSame('handled', $this->invoke($router));
        $this->assertSame($this->app, $seenByExceptionHandler);
        $this->assertBackToApp();
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testHierarchyGroupExceptionHandlerRunsUnderTheGroupSession(): void
    {
        define('F4_TEST_SESSION_HANDLERS_HIERARCHY', true);
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new RecordingSessionHandler('route', $this->log);
        $seenByExceptionHandler = null;
        $router = new Router();
        $router->addRouteGroup(
            RouteGroup::withRoutes(Route::get('/test', fn() => throw new TestException())->setSessionHandler($route))
                ->setSessionHandler($group)
                ->on(TestException::class, function () use (&$seenByExceptionHandler): string {
                    $seenByExceptionHandler = self::getCurrentSessionHandler();
                    return 'handled';
                })
        );
        $this->assertSame('handled', $this->invoke($router));
        $this->assertSame($group, $seenByExceptionHandler);
        $this->assertBackToApp();
    }
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRouteExceptionHandlerRunsInsideTheRouteSession(): void
    {
        define('F4_TEST_SESSION_HANDLERS_HIERARCHY', true);
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new RecordingSessionHandler('route', $this->log);
        $seen = [];
        $router = new Router();
        $router->addRouteGroup(
            RouteGroup::withRoutes(
                Route::get('/test', fn() => throw new TestException())
                    ->setSessionHandler($route)
                    ->before(function () use (&$seen): void {
                        $seen['route.before'] = self::getCurrentSessionHandler();
                    })
                    ->on(TestException::class, function () use (&$seen): string {
                        $seen['route.on'] = self::getCurrentSessionHandler();
                        return 'handled';
                    })
            )
                ->setSessionHandler($group)
                ->after(function () use (&$seen): void {
                    $seen['group.after'] = self::getCurrentSessionHandler();
                })
        );
        $this->assertSame('handled', $this->invoke($router));
        $this->assertSame(['route.before' => $route, 'route.on' => $route, 'group.after' => $group], $seen);
        $this->assertBackToApp();
    }
    public static function failures(): array
    {
        return [
            'start returns false' => ['false', null],
            'start throws' => ['throw', null],
            'commit returns false' => [null, 'false'],
            'commit throws' => [null, 'throw'],
        ];
    }
    #[DataProvider('failures')]
    public function testAFailedSwitchIsHandledByTheRouterUnderTheAppSession(?string $failStart, ?string $failCommit): void
    {
        $route = new FailingSessionHandler('route', $this->log, failStart: $failStart, failCommit: $failCommit);
        $routeRan = false;
        $seen = null;
        $router = new Router();
        $router->addRoute(Route::get('/test', function () use (&$routeRan): string {
            $routeRan = true;
            return 'ran';
        })->setSessionHandler($route));
        $router->on(SessionRuntimeException::class, function (SessionRuntimeException $exception) use (&$seen): string {
            $seen = [$exception->getMessage(), self::getCurrentSessionHandler()];
            return 'handled';
        });
        $this->assertSame('handled', $this->invoke($router));
        $this->assertSame([$failStart === null ? 'Failed to save the session' : 'Failed to start the session', $this->app], $seen);
        $this->assertSame($failStart === null, $routeRan, 'the route runs only if its session started');
        $this->assertSame([
            'app.commit', 'route.start',
            ...($failStart === null ? ['route.commit'] : []),
            'app.start',
        ], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
    #[DataProvider('failures')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAFailedHierarchicalSwitchIsHandledByTheGroupUnderTheGroupSession(?string $failStart, ?string $failCommit): void
    {
        define('F4_TEST_SESSION_HANDLERS_HIERARCHY', true);
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new FailingSessionHandler('route', $this->log, failStart: $failStart, failCommit: $failCommit);
        $seenByGroup = null;
        $routerHandled = false;
        $router = new Router();
        $router->on(Throwable::class, function () use (&$routerHandled): string {
            $routerHandled = true;
            return 'handled by the router';
        });
        $router->addRouteGroup(
            RouteGroup::withRoutes(Route::get('/test', fn() => 'ran')->setSessionHandler($route))
                ->setSessionHandler($group)
                ->on(SessionRuntimeException::class, function () use (&$seenByGroup): string {
                    $seenByGroup = self::getCurrentSessionHandler();
                    return 'handled by the group';
                })
        );
        $this->assertSame('handled by the group', $this->invoke($router));
        $this->assertSame($group, $seenByGroup);
        $this->assertFalse($routerHandled);
        $this->assertSame([
            'app.commit', 'group.start', 'group.commit', 'route.start',
            ...($failStart === null ? ['route.commit'] : []),
            'group.start', 'group.commit', 'app.start',
        ], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
    public function testSessionlessRoute(): void
    {
        $router = new Router();
        $router->addRoute(Route::get('/test', fn() => [self::getCurrentSessionHandler(), self::getCurrentSessionHandler()->get('anything')])->setSessionHandler(null));
        [$current, $value] = $this->invoke($router);
        $this->assertInstanceOf(NullSessionHandler::class, $current);
        $this->assertNull($value);
        $this->assertSame(['app.commit', 'app.start'], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
}
