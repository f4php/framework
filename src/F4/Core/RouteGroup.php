<?php

declare(strict_types=1);

namespace F4\Core;

use Throwable;

use F4\Config;
use F4\HookManager;
use F4\SessionRuntime;
use F4\SessionRuntimeLevel;
use F4\Core\ExceptionHandlerTrait;
use F4\Core\MiddlewareAwareTrait;
use F4\Core\Route;
use F4\Core\SessionHandlerAwareTrait;

use function array_find;
use function array_map;
use function array_reduce;
use function is_array;

class RouteGroup implements RouteGroupInterface
{
    use ExceptionHandlerTrait;
    use MiddlewareAwareTrait;
    use SessionHandlerAwareTrait;

    protected string $pathPrefix = '';
    protected array $routes = [];

    final public function __construct(string $pathPrefix = '', array $routes = [])
    {
        $this->setPathPrefix($pathPrefix);
        $this->addRoutes($routes);
    }
    public function addRoute(Route|string $routeOrPath, ?callable $handler = null): Route
    {
        return $this->routes[] = match ($routeOrPath instanceof Route) {
            true => $routeOrPath,
            default => new Route(pathDefinition: $routeOrPath, handler: $handler)
        };
    }
    public function addRoutes(...$routes): static
    {
        $routes = array_reduce($routes, function (array $result, array|Route $route) {
            return [
                ...$result,
                ...match (is_array($route)) {
                    true => [...$route],
                    false => [$route]
                }
            ];
        }, []);
        (function (Route ...$routes): void{})(...$routes);
        array_map(
            callback: $this->addRoute(...),
            array: $routes
        );
        return $this;
    }
    public static function withRoutes(...$routes): static
    {
        return new static()->addRoutes(...$routes);
    }
    public static function fromRoutes(...$routes): static
    {
        return self::withRoutes(...$routes);
    }
    public function getRoutes(): array
    {
        return $this->routes;
    }
    public function setPathPrefix(string $pathPrefix): static
    {
        $this->pathPrefix = $pathPrefix;
        return $this;
    }
    public function getPathPrefix(): string
    {
        return $this->pathPrefix;
    }
    public function hasMatchingRoute(RequestInterface $request, ResponseInterface $response): bool
    {
        return array_reduce(
            array: $this->routes,
            callback: fn($result, Route $route): bool =>
                $result || $route->checkMatch(request: $request, response: $response, pathPrefix: $this->pathPrefix),
            initial: false,
        );
    }
    public function getMatchingRoute(RequestInterface $request, ResponseInterface $response): ?Route
    {
        return array_find(
            array: $this->routes,
            callback: fn(Route $route): bool =>
                $route->checkMatch(request: $request, response: $response, pathPrefix: $this->pathPrefix)
        );
    }
    public function invoke(RequestInterface &$request, ResponseInterface &$response): mixed
    {
        $result = null;
        if ($route = $this->getMatchingRoute(request: $request, response: $response)) {
            try {
                if (isset($this->requestMiddleware)) {
                    HookManager::triggerHook(hookName: HookManager::BEFORE_ROUTE_GROUP_REQUEST_MIDDLEWARE, context: ['request' => $request, 'routeGroup' => $this, 'middleware' => $this->requestMiddleware]);
                    $request = match (($requestMiddlewareResult = $this->invokeRequestMiddleware(request: $request, response: $response, context: $this)) instanceof RequestInterface) {
                        true => $requestMiddlewareResult,
                        default => $request
                    };
                    HookManager::triggerHook(hookName: HookManager::AFTER_ROUTE_GROUP_REQUEST_MIDDLEWARE, context: ['request' => $request, 'routeGroup' => $this, 'middleware' => $this->requestMiddleware]);
                }
                HookManager::triggerHook(hookName: HookManager::BEFORE_ROUTE_GROUP, context: ['routeGroup' => $this]);
                /**
                 * In hierarchy mode the route's own session handler applies to the route only.
                 * Otherwise the Router has already applied the most specific handler to the whole group.
                 */
                $routeSessionHandler = $this->useSessionHierarchy() ? $route->getSessionHandler() : null;
                if ($routeSessionHandler) {
                    SessionRuntime::close();
                    SessionRuntime::set(SessionRuntimeLevel::ROUTE, $routeSessionHandler);
                    SessionRuntime::start();
                }
                try {
                    $result = $route->invoke($request, $response, $this->pathPrefix);
                } finally {
                    if ($routeSessionHandler) {
                        SessionRuntime::close();
                        SessionRuntime::set(SessionRuntimeLevel::ROUTE, null);
                        SessionRuntime::start();
                    }
                }
                HookManager::triggerHook(hookName: HookManager::AFTER_ROUTE_GROUP, context: ['routeGroup' => $this]);
                if (isset($this->responseMiddleware)) {
                    HookManager::triggerHook(hookName: HookManager::BEFORE_ROUTE_GROUP_RESPONSE_MIDDLEWARE, context: ['response' => $response, 'routeGroup' => $this, 'middleware' => $this->responseMiddleware]);
                    $response = match (($responseMiddlewareResult = $this->invokeResponseMiddleware(response: $response, request: $request, context: $this)) instanceof ResponseInterface) {
                        true => $responseMiddlewareResult,
                        default => $response
                    };
                    HookManager::triggerHook(hookName: HookManager::AFTER_ROUTE_GROUP_RESPONSE_MIDDLEWARE, context: ['response' => $response, 'routeGroup' => $this, 'middleware' => $this->responseMiddleware]);
                }
            } catch (Throwable $exception) {
                foreach ($this->exceptionHandlers as $className => $handler) {
                    if (!$className || ($exception instanceof $className)) {
                        if (($result = ($handler)($exception, $request, $response, $route, $this)) instanceof ResponseInterface) {
                            $response = $result;
                            return null;
                        }
                        $response->setData($result);
                        return $result;
                    }
                }
                throw $exception;
            }
        }
        return $result;
    }
    protected function useSessionHierarchy(): bool
    {
        return Config::SESSION_HANDLERS_HIERARCHY;
    }
}
