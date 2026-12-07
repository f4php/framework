<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use InvalidArgumentException;
use LogicException;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use F4\Config;
use F4\SessionRuntime;
use F4\SessionRuntimeLevel;
use F4\Core\SessionHandler;

use function file_exists;
use function ini_set;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;

final class SessionHandlerTest extends TestCase
{
    protected string $savePath;

    protected function setUp(): void
    {
        SessionRuntime::reset();
        $this->savePath = sys_get_temp_dir() . '/f4-session-test-' . uniqid();
        mkdir($this->savePath);
        ini_set('session.save_path', $this->savePath);
        ini_set('session.use_strict_mode', '0');
        $_COOKIE = [];
    }
    protected function tearDown(): void
    {
        SessionRuntime::reset();
    }
    public function testDefaultsComeFromConfig(): void
    {
        $handler = new SessionHandler();
        $this->assertSame(Config::SESSION_COOKIE_NAME, $handler->getName());
        $this->assertSame([
            'lifetime' => Config::SESSION_LIFETIME,
            'path' => Config::SESSION_PATH,
            'domain' => Config::SESSION_DOMAIN ?? '',
            'secure' => Config::SESSION_SECURE_ONLY,
            'httponly' => Config::SESSION_HTTP_ONLY,
            'samesite' => Config::SESSION_SAME_SITE,
        ], $handler->getParameters());
    }
    public function testOverridesApply(): void
    {
        $handler = new SessionHandler(name: 'API_SID', parameters: ['path' => '/api']);
        $this->assertSame('API_SID', $handler->getName());
        $this->assertSame('/api', $handler->getParameters()['path']);
        $this->assertSame(Config::SESSION_LIFETIME, $handler->getParameters()['lifetime']);
    }
    public function testUnknownParameterThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SessionHandler(parameters: ['colour' => 'blue']);
    }
    public function testGetOnHandlerThatIsNotCurrentThrows(): void
    {
        $this->expectException(LogicException::class);
        new SessionHandler()->get('key');
    }
    #[RunInSeparateProcess]
    public function testStartRegistersItselfAndUsesItsStorage(): void
    {
        $storage = new RecordingStorage();
        $handler = new SessionHandler(storage: $storage, name: 'X');
        $_COOKIE['X'] = 'xsessionid1';
        SessionRuntime::set(SessionRuntimeLevel::APP, $handler);
        $this->assertTrue(SessionRuntime::start());
        $this->assertSame('X', session_name());
        $this->assertSame('xsessionid1', session_id());
        $this->assertContains('read', $storage->calls);
        $handler->set('a', 1);
        $this->assertTrue(SessionRuntime::close());
        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame('a|i:1;', $storage->data['xsessionid1']);
    }
    #[RunInSeparateProcess]
    public function testSwitchingStoresAndBack(): void
    {
        $app = new SessionHandler();
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'appsessionid1';
        SessionRuntime::set(SessionRuntimeLevel::APP, $app);
        $this->assertTrue(SessionRuntime::start());
        $app->set('a', 1);

        // Switch to a route session with its own store and cookie
        $storage = new RecordingStorage();
        $route = new SessionHandler(storage: $storage, name: 'X');
        $_COOKIE['X'] = 'xsessionid1';
        SessionRuntime::close();
        SessionRuntime::set(SessionRuntimeLevel::ROUTE, $route);
        SessionRuntime::start();
        $this->assertSame('xsessionid1', session_id(), 'the route session reads its own cookie, not the app id');
        $this->assertNull($route->get('a'), 'app data is not visible to the route session');
        $route->set('b', 2);

        // Switch back to the app session
        SessionRuntime::close();
        SessionRuntime::set(SessionRuntimeLevel::ROUTE, null);
        SessionRuntime::start();
        $this->assertSame(Config::SESSION_COOKIE_NAME, session_name());
        $this->assertSame('appsessionid1', session_id());
        $this->assertSame(1, $app->get('a'), 'native storage is used again after a custom store');
        $this->assertNull($app->get('b'));
        SessionRuntime::close();

        $this->assertSame('b|i:2;', $storage->data['xsessionid1']);
        $this->assertTrue(file_exists("{$this->savePath}/sess_appsessionid1"), 'the app session is in the native files store');
    }
    #[RunInSeparateProcess]
    public function testStartingWhileAnotherSessionIsActiveThrows(): void
    {
        SessionRuntime::set(SessionRuntimeLevel::APP, new SessionHandler());
        SessionRuntime::start();
        $this->expectException(LogicException::class);
        new SessionHandler(name: 'X')->start();
    }
}
