<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ArrayObject;

use PHPUnit\Framework\TestCase;

use F4\SessionRuntime;
use F4\SessionRuntimeLevel;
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
    protected ArrayObject $log;
    protected RecordingSessionHandler $app;

    protected function setUp(): void
    {
        SessionRuntime::reset();
        $this->log = new ArrayObject();
        $this->app = new RecordingSessionHandler('app', $this->log);
        SessionRuntime::set(SessionRuntimeLevel::APP, $this->app);
    }
    protected function tearDown(): void
    {
        SessionRuntime::reset();
    }
    protected function invoke(Router $router): mixed
    {
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        return $router->invokeMatchingRoutes(request: $request, response: $response);
    }
    protected function assertBackToApp(): void
    {
        $this->assertSame($this->app, SessionRuntime::current());
        $this->assertNull(SessionRuntime::get(SessionRuntimeLevel::ROUTE_GROUP));
        $this->assertNull(SessionRuntime::get(SessionRuntimeLevel::ROUTE));
    }

    public function testNoHandlersLeaveTheAppSessionAlone(): void
    {
        $router = new Router();
        $router->addRoute('GET /test', fn() => SessionRuntime::current());
        $this->assertSame($this->app, $this->invoke($router));
        $this->assertSame([], $this->log->getArrayCopy());
    }
    public function testRouteHandlerOnly(): void
    {
        $route = new RecordingSessionHandler('route', $this->log);
        $router = new Router();
        $router->addRoute(Route::get('/test', fn() => [SessionRuntime::current(), SessionRuntime::get(SessionRuntimeLevel::ROUTE_GROUP)])->setSessionHandler($route));
        [$current, $groupLevel] = $this->invoke($router);
        $this->assertSame($route, $current);
        $this->assertNull($groupLevel);
        $this->assertSame(['app.commit', 'route.start', 'route.commit', 'app.start'], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
    public function testGroupHandlerOnly(): void
    {
        $group = new RecordingSessionHandler('group', $this->log);
        $router = new Router();
        $router->addRouteGroup(RouteGroup::withRoutes(Route::get('/test', fn() => SessionRuntime::current()))->setSessionHandler($group));
        $this->assertSame($group, $this->invoke($router));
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
            RouteGroup::withRoutes(Route::get('/test', fn() => SessionRuntime::current())->setSessionHandler($route))
                ->setSessionHandler($group)
                ->before(function (RequestInterface $request, ResponseInterface $response) use (&$seenByGroupMiddleware): void {
                    $seenByGroupMiddleware = SessionRuntime::current();
                })
        );
        $this->assertSame($route, $this->invoke($router));
        $this->assertSame($route, $seenByGroupMiddleware, 'group middleware runs under the most specific session');
        $this->assertSame(['app.commit', 'route.start', 'route.commit', 'app.start'], $this->log->getArrayCopy(), 'the group handler is never started');
        $this->assertBackToApp();
    }
    public function testHierarchyAppliesEachLevelInTurn(): void
    {
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new RecordingSessionHandler('route', $this->log);
        $seenByGroupMiddleware = null;
        $seenAfterRoute = null;
        $router = new HierarchicalRouter();
        $router->addRouteGroup(
            HierarchicalRouteGroup::withRoutes(Route::get('/test', fn() => SessionRuntime::current())->setSessionHandler($route))
                ->setSessionHandler($group)
                ->before(function (RequestInterface $request, ResponseInterface $response) use (&$seenByGroupMiddleware): void {
                    $seenByGroupMiddleware = SessionRuntime::current();
                })
                ->after(function (ResponseInterface $response, RequestInterface $request) use (&$seenAfterRoute): void {
                    $seenAfterRoute = SessionRuntime::current();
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
            $seenByExceptionHandler = SessionRuntime::current();
            return 'handled';
        });
        $this->assertSame('handled', $this->invoke($router));
        $this->assertSame($this->app, $seenByExceptionHandler);
        $this->assertBackToApp();
    }
    public function testHierarchyGroupExceptionHandlerRunsUnderTheGroupSession(): void
    {
        $group = new RecordingSessionHandler('group', $this->log);
        $route = new RecordingSessionHandler('route', $this->log);
        $seenByExceptionHandler = null;
        $router = new HierarchicalRouter();
        $router->addRouteGroup(
            HierarchicalRouteGroup::withRoutes(Route::get('/test', fn() => throw new TestException())->setSessionHandler($route))
                ->setSessionHandler($group)
                ->on(TestException::class, function () use (&$seenByExceptionHandler): string {
                    $seenByExceptionHandler = SessionRuntime::current();
                    return 'handled';
                })
        );
        $this->assertSame('handled', $this->invoke($router));
        $this->assertSame($group, $seenByExceptionHandler);
        $this->assertBackToApp();
    }
    public function testSessionlessRoute(): void
    {
        $router = new Router();
        $router->addRoute(Route::get('/test', fn() => [SessionRuntime::current(), SessionRuntime::current()->get('anything')])->setSessionHandler(null));
        [$current, $value] = $this->invoke($router);
        $this->assertInstanceOf(NullSessionHandler::class, $current);
        $this->assertNull($value);
        $this->assertSame(['app.commit', 'app.start'], $this->log->getArrayCopy());
        $this->assertBackToApp();
    }
}
