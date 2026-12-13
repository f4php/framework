<?php

declare(strict_types=1);

namespace F4\Tests\Core;

use PHPUnit\Framework\TestCase;

use Attribute;

use F4\Core\RequestInterface;
use F4\Core\ResponseInterface;
use F4\Core\Route;
use F4\Core\Validator\IsNotEmpty;
use F4\Core\Validator\ValidationContextInterface;
use F4\Core\Validator\ValidationFailedException;
use F4\Core\Validator\ValidatorAttributeInterface;

#[Attribute(Attribute::TARGET_PARAMETER)]
final class RecordingValidator implements ValidatorAttributeInterface
{
    public static int $calls = 0;
    public function getFilteredValue(mixed $value, ValidationContextInterface $context): mixed
    {
        self::$calls++;
        return $value;
    }
}

/**
 * Route parameters are validated after the route's request middleware,
 * which sees raw parameters only.
 */
final class RouteValidationOrderTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingValidator::$calls = 0;
    }

    public function testShortCircuitPrecedesValidationErrors(): void
    {
        $handlerCalled = false;
        $route = Route::get('/entity', function (#[IsNotEmpty] string $name) use (&$handlerCalled): string {
            $handlerCalled = true;
            return $name;
        })
            ->before(fn (RequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withStatus(403));
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/entity', queryString: 'name=');
        $response = new MockResponse();
        $result = $route->invoke(request: $request, response: $response);
        $this->assertNull($result);
        $this->assertFalse($handlerCalled);
        $this->assertSame(403, $response->getStatusCode());
    }

    public function testShortCircuitPrecedesValidatorCode(): void
    {
        $route = Route::get('/entity/{id}', fn (#[RecordingValidator] string $id): string => $id)
            ->before(fn (RequestInterface $request, ResponseInterface $response): ResponseInterface => $response->withStatus(403));
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/entity/123');
        $response = new MockResponse();
        $route->invoke(request: $request, response: $response);
        $this->assertSame(0, RecordingValidator::$calls);
    }

    public function testMiddlewareSeesRawParametersOnly(): void
    {
        $seen = null;
        $route = Route::get('/entity', fn (int $page): int => $page)
            ->before(function (RequestInterface $request) use (&$seen): void {
                $seen = [$request->getParameters(), $request->getValidatedParameters()];
            });
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/entity', queryString: 'page=5');
        $response = new MockResponse();
        $this->assertSame(5, $route->invoke(request: $request, response: $response));
        $this->assertSame('5', $seen[0]['page']);
        $this->assertSame([], $seen[1]);
        $this->assertSame(['page' => 5], $request->getValidatedParameters());
    }

    public function testValidationStillRunsWhenMiddlewarePassesThrough(): void
    {
        $this->expectException(ValidationFailedException::class);
        $route = Route::get('/entity', fn (#[IsNotEmpty] string $name): string => $name)
            ->before(function (): void {});
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/entity', queryString: 'name=');
        $response = new MockResponse();
        $route->invoke(request: $request, response: $response);
    }

    public function testValidationRunsOnceOnReplacedRequest(): void
    {
        $route = Route::get('/entity', fn (#[RecordingValidator] string $name): string => $name)
            ->before(fn (): RequestInterface => new MockRequest(requestMethod: 'GET', requestPath: '/entity', queryString: 'name=replaced'));
        $request = new MockRequest(requestMethod: 'GET', requestPath: '/entity', queryString: 'name=original');
        $response = new MockResponse();
        $this->assertSame('replaced', $route->invoke(request: $request, response: $response));
        $this->assertSame(1, RecordingValidator::$calls);
        $this->assertSame('replaced', $request->getValidatedParameter('name'));
    }
}
