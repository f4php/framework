<?php

declare(strict_types=1);

namespace F4\Tests\Core;

use PHPUnit\Framework\TestCase;

use F4\HookManager;

use F4\Core\RequestInterface;
use F4\Core\ResponseInterface;
use F4\Core\Route;
use F4\Core\RouteGroup;
use F4\Core\Router;

/**
 * A ResponseInterface returned from before() short-circuits its level:
 * inner levels, the handler and that level's own after() are skipped,
 * while after() of every enclosing level still runs.
 */
final class MiddlewareShortCircuitTest extends TestCase
{
    protected function setUp(): void
    {
        HookManager::resetHooks();
    }
    protected function tearDown(): void
    {
        HookManager::resetHooks();
    }

    /**
     * Builds a router with one group and one route, logging every middleware and the handler.
     * The level named in $shortCircuitAt returns $shortCircuitResponse from its before().
     */
    private function buildRouter(array &$log, ?string $shortCircuitAt, ?ResponseInterface $shortCircuitResponse = null): Router
    {
        // Plain closures, not arrow functions: arrow functions would capture $log by value
        $before = function (string $level) use (&$log, $shortCircuitAt, $shortCircuitResponse): callable {
            return function (RequestInterface $request, ResponseInterface $response) use (&$log, $level, $shortCircuitAt, $shortCircuitResponse): mixed {
                $log[] = "{$level}:before";
                return $level === $shortCircuitAt ? $shortCircuitResponse : null;
            };
        };
        $after = function (string $level) use (&$log): callable {
            return function (ResponseInterface $response) use (&$log, $level): ResponseInterface {
                $log[] = "{$level}:after";
                return $response->withAddedHeader('X-After', $level);
            };
        };
        $router = new Router();
        $router->before($before('global'))->after($after('global'));
        $router->addRouteGroup(
            RouteGroup::withRoutes(
                Route::get('/test', function () use (&$log): string {
                    $log[] = 'handler';
                    return 'handler-result';
                })
                    ->before($before('route'))
                    ->after($after('route')),
            )
                ->before($before('group'))
                ->after($after('group'))
        );
        return $router;
    }

    public function testNoShortCircuitRunsEverything(): void
    {
        $log = [];
        $router = $this->buildRouter($log, null);
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $result = $router->invokeMatchingRoutes(request: $request, response: $response);
        $this->assertSame('handler-result', $result);
        $this->assertSame(['global:before', 'group:before', 'route:before', 'handler', 'route:after', 'group:after', 'global:after'], $log);
    }

    public function testGlobalShortCircuit(): void
    {
        $log = [];
        $shortCircuitResponse = (new MockResponse())->withStatus(503);
        $router = $this->buildRouter($log, 'global', $shortCircuitResponse);
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $result = $router->invokeMatchingRoutes(request: $request, response: $response);
        $this->assertNull($result);
        $this->assertSame(['global:before'], $log);
        $this->assertSame($shortCircuitResponse, $response);
        $this->assertSame(503, $response->getStatusCode());
    }

    public function testGlobalShortCircuitWithoutMatchingRoute(): void
    {
        $log = [];
        $shortCircuitResponse = (new MockResponse())->withStatus(503);
        $router = $this->buildRouter($log, 'global', $shortCircuitResponse);
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/no-such-route');
        $response = new MockResponse();
        $router->invokeMatchingRoutes(request: $request, response: $response);
        $this->assertSame(['global:before'], $log);
        $this->assertSame(503, $response->getStatusCode());
    }

    public function testGroupShortCircuit(): void
    {
        $log = [];
        $shortCircuitResponse = (new MockResponse())->withStatus(401);
        $router = $this->buildRouter($log, 'group', $shortCircuitResponse);
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $result = $router->invokeMatchingRoutes(request: $request, response: $response);
        $this->assertNull($result);
        $this->assertSame(['global:before', 'group:before', 'global:after'], $log);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame(['global'], $response->getHeader('X-After'));
    }

    public function testRouteShortCircuit(): void
    {
        $log = [];
        $shortCircuitResponse = (new MockResponse())->withStatus(403);
        $router = $this->buildRouter($log, 'route', $shortCircuitResponse);
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $result = $router->invokeMatchingRoutes(request: $request, response: $response);
        $this->assertNull($result);
        $this->assertSame(['global:before', 'group:before', 'route:before', 'group:after', 'global:after'], $log);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(['group', 'global'], $response->getHeader('X-After'));
    }

    public function testGroupShortCircuitWithoutRouter(): void
    {
        $handlerCalled = false;
        $routeGroup = RouteGroup::withRoutes(
            Route::get('/test', function () use (&$handlerCalled): string {
                $handlerCalled = true;
                return 'handler-result';
            }),
        )
            ->before(fn (RequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withStatus(302)->withHeader('Location', '/login'))
            ->after(function (): void {
                $this->fail('Group after() must not run when its before() short-circuits');
            });
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $result = $routeGroup->invoke(request: $request, response: $response);
        $this->assertNull($result);
        $this->assertFalse($handlerCalled);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/login', $response->getHeaderLine('Location'));
    }

    public function testRequestStillReplacedWhenRequestIsReturned(): void
    {
        $router = new Router();
        $router->before(fn (RequestInterface $request): RequestInterface => $request->withHeader('X-Test', 'global'));
        $router->addRouteGroup(
            RouteGroup::withRoutes(
                Route::get('/test', fn (): string => 'handler-result')
                    ->after(fn (ResponseInterface $response, RequestInterface $request): ResponseInterface => $response->withHeader('X-Seen', $request->getHeaderLine('X-Test'))),
            )
        );
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
        $response = new MockResponse();
        $result = $router->invokeMatchingRoutes(request: $request, response: $response);
        $this->assertSame('handler-result', $result);
        $this->assertSame('global', $response->getHeaderLine('X-Seen'));
    }

    public function testAfterMiddlewareHooksFireOnShortCircuit(): void
    {
        $fired = [];
        HookManager::addHook(hookName: HookManager::AFTER_REQUEST_MIDDLEWARE, callback: function () use (&$fired): void {
            $fired[] = 'global';
        });
        HookManager::addHook(hookName: HookManager::AFTER_ROUTE_GROUP_REQUEST_MIDDLEWARE, callback: function () use (&$fired): void {
            $fired[] = 'group';
        });
        HookManager::addHook(hookName: HookManager::AFTER_ROUTE_REQUEST_MIDDLEWARE, callback: function () use (&$fired): void {
            $fired[] = 'route';
        });
        foreach (['global' => ['global'], 'group' => ['global', 'group'], 'route' => ['global', 'group', 'route']] as $level => $expected) {
            $fired = [];
            $log = [];
            $router = $this->buildRouter($log, $level, new MockResponse());
            $request = new MockRequest(requestMethod: 'GET', requestPath: '/test');
            $response = new MockResponse();
            $router->invokeMatchingRoutes(request: $request, response: $response);
            $this->assertSame($expected, $fired, "Short-circuit at '{$level}'");
        }
    }
}
