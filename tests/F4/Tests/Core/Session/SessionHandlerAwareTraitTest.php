<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use InvalidArgumentException;
use stdClass;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use F4\Core\NullSessionHandler;
use F4\Core\Route;
use F4\Core\RouteGroup;
use F4\Core\SessionHandler;

final class SessionHandlerAwareTraitTest extends TestCase
{
    public static function scopes(): array
    {
        return [
            'route' => [fn() => Route::get('/', fn() => null)],
            'route group' => [fn() => new RouteGroup()],
        ];
    }
    #[DataProvider('scopes')]
    public function testUnsetMeansInherit(callable $makeScope): void
    {
        $this->assertNull($makeScope()->getSessionHandler());
    }
    #[DataProvider('scopes')]
    public function testNullMeansSessionless(callable $makeScope): void
    {
        $this->assertInstanceOf(NullSessionHandler::class, $makeScope()->setSessionHandler(null)->getSessionHandler());
    }
    #[DataProvider('scopes')]
    public function testClassNameIsInstantiated(callable $makeScope): void
    {
        $this->assertInstanceOf(NullSessionHandler::class, $makeScope()->setSessionHandler(NullSessionHandler::class)->getSessionHandler());
        $this->assertInstanceOf(SessionHandler::class, $makeScope()->setSessionHandler(SessionHandler::class)->getSessionHandler());
    }
    #[DataProvider('scopes')]
    public function testF4InstanceIsStoredAsIs(callable $makeScope): void
    {
        $handler = new SessionHandler(name: 'API_SID');
        $this->assertSame($handler, $makeScope()->setSessionHandler($handler)->getSessionHandler());
    }
    #[DataProvider('scopes')]
    public function testPlainHandlerIsWrapped(callable $makeScope): void
    {
        $storage = new RecordingStorage();
        $handler = $makeScope()->setSessionHandler($storage)->getSessionHandler();
        $this->assertInstanceOf(SessionHandler::class, $handler);
        $handler->read('some-id');
        $this->assertSame(['read'], $storage->calls);
        $this->assertInstanceOf(SessionHandler::class, $makeScope()->setSessionHandler(RecordingStorage::class)->getSessionHandler());
    }
    #[DataProvider('scopes')]
    public function testNonHandlerClassNameThrows(callable $makeScope): void
    {
        $this->expectException(InvalidArgumentException::class);
        $makeScope()->setSessionHandler(stdClass::class);
    }
    #[DataProvider('scopes')]
    public function testSecondCallThrows(callable $makeScope): void
    {
        $this->expectException(InvalidArgumentException::class);
        $makeScope()->setSessionHandler(null)->setSessionHandler(null);
    }
}
