<?php

declare(strict_types=1);

namespace F4\Core;

use Closure;
use F4\Core\RequestInterface;
use F4\Core\RequestMiddleware;
use F4\Core\ResponseInterface;
use F4\Core\ResponseMiddleware;
use F4\Core\Route;
use F4\Core\SessionHandlerInterface;
use SessionHandlerInterface as PhpSessionHandlerInterface;

interface RouteGroupInterface
{
    public function setRequestMiddleware(RequestMiddleware|callable $requestMiddleware): static;
    public function before(RequestMiddleware|callable $requestMiddleware): static;
    public function setResponseMiddleware(ResponseMiddleware|callable $requestMiddleware): static;
    public function after(ResponseMiddleware|callable $requestMiddleware): static;
    public function addExceptionHandler(string $exceptionClassName, callable $exceptionHandler): static;
    public function on(string $exceptionClassName, callable $exceptionHandler): static;
    public function getExceptionHandler(string $exceptionClass): ?Closure;
    public function getExceptionHandlers(): array;
    public function setSessionHandler(PhpSessionHandlerInterface|string|null $sessionHandler): static;
    public function getSessionHandler(): ?SessionHandlerInterface;
    public function hasMatchingRoute(RequestInterface $request, ResponseInterface $response): bool;
    public function getMatchingRoute(RequestInterface $request, ResponseInterface $response): ?Route;
    public function invoke(RequestInterface &$request, ResponseInterface &$response): mixed;
    public function addRoutes(...$routes): static;
    public function setPathPrefix(string $pathPrefix): static;
    public function getPathPrefix(): string;
    public static function withRoutes(...$routes): static;
    public static function fromRoutes(...$routes): static;

}
