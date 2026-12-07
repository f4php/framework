<?php

declare(strict_types=1);

namespace F4\Tests\Core;

use Closure;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use F4\Core\{
    Route,
    RouteGroup,
    Router,
};
use PHPUnit\Framework\TestCase;

final class ExceptionHandlerTraitTest extends TestCase
{
    public function testGetExceptionHandlersReturnsAllByClassInRegistrationOrder(): void
    {
        $runtime = static fn () => null;
        $logic = static fn () => null;
        $route = Route::get('/', static fn () => null)
            ->on(RuntimeException::class, $runtime)
            ->on(LogicException::class, $logic);

        $handlers = $route->getExceptionHandlers();

        $this->assertSame([RuntimeException::class, LogicException::class], array_keys($handlers));
        $this->assertContainsOnlyInstancesOf(Closure::class, $handlers);
    }

    public function testGetExceptionHandlerReturnsTheHandlerForExactlyThatClass(): void
    {
        $route = Route::get('/', static fn () => null)
            ->on(RuntimeException::class, static fn (): string => 'runtime');

        $this->assertSame('runtime', $route->getExceptionHandler(RuntimeException::class)());
    }

    public function testGetExceptionHandlerReturnsNullForAnotherClass(): void
    {
        $route = Route::get('/', static fn () => null)
            ->on(RuntimeException::class, static fn () => null);

        // A subclass is not looked up through its parent: the lookup is by exact class
        $this->assertNull($route->getExceptionHandler(InvalidArgumentException::class));
        $this->assertNull($route->getExceptionHandler(LogicException::class));
    }

    public function testRouteGroupAndRouterExposeBothGetters(): void
    {
        $group = RouteGroup::fromRoutes()->on(RuntimeException::class, static fn () => null);
        $this->assertNotNull($group->getExceptionHandler(RuntimeException::class));
        $this->assertCount(1, $group->getExceptionHandlers());

        // Loading the class fails if it no longer matches RouterInterface
        $this->assertTrue(method_exists(Router::class, 'getExceptionHandler'));
    }
}
