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
use F4\Core\NullSessionHandler;
use F4\Core\SessionHandler;

use function file_exists;
use function ini_set;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;

final class SessionHandlerTest extends TestCase
{
    use ResetsSessionRuntime;

    protected string $savePath;

    protected function setUp(): void
    {
        $this->resetSessionRuntime();
        $this->savePath = sys_get_temp_dir() . '/f4-session-test-' . uniqid();
        mkdir($this->savePath);
        ini_set('session.save_path', $this->savePath);
        ini_set('session.use_strict_mode', '0');
        $_COOKIE = [];
    }
    protected function tearDown(): void
    {
        $this->resetSessionRuntime();
    }
    /**
     * As in a running app, where F4's error handler turns warnings into exceptions.
     */
    private function failOnWarnings(): void
    {
        set_error_handler(fn(int $errno, string $errstr) => throw new \ErrorException($errstr, 0, $errno));
    }

    // Configuration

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

    // A handler on its own, without SessionRuntime

    #[RunInSeparateProcess]
    public function testAHandlerWorksWithoutTheRuntime(): void
    {
        $storage = new RecordingStorage();
        $_COOKIE['X'] = 'xsessionid1';
        $handler = new SessionHandler(storage: $storage, name: 'X');
        $this->assertFalse($handler->started);
        $handler->set('a', 1);
        $this->assertTrue($handler->started);
        $this->assertSame('X', session_name());
        $this->assertSame('xsessionid1', session_id());
        $this->assertTrue($handler->commit());
        $this->assertFalse($handler->started);
        $this->assertSame('a|i:1;', $storage->data['xsessionid1']);
        // Used again after a commit, the handler reopens its own session
        $this->assertSame(1, $handler->get('a'));
        $this->assertSame('xsessionid1', session_id());
    }
    #[RunInSeparateProcess]
    public function testCommitWithoutASessionSucceeds(): void
    {
        $this->assertTrue(new SessionHandler()->commit());
    }
    #[RunInSeparateProcess]
    public function testStartingWhileAnotherSessionIsActiveThrows(): void
    {
        new SessionHandler()->start();
        $this->expectException(LogicException::class);
        new SessionHandler(name: 'X')->start();
    }
    #[RunInSeparateProcess]
    public function testAPlainStoreCanStartAFreshSession(): void
    {
        $this->failOnWarnings();
        $storage = new PlainStorage();
        $handler = new SessionHandler(storage: $storage, name: 'X');
        $this->assertTrue($handler->start());
        $id = session_id();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id, 'a fresh id is generated');
        $handler->set('a', 1);
        $handler->commit();
        $this->assertSame('a|i:1;', $storage->data[$id]);
    }
    #[RunInSeparateProcess]
    public function testAFailedWriteFailsTheCommitUnderF4sErrorHandler(): void
    {
        // PHP reports a failed write only as a warning; F4's error handler turns it into an exception
        $this->failOnWarnings();
        $storage = new class extends PlainStorage {
            public function write(string $id, string $data): bool
            {
                return false;
            }
        };
        $handler = new SessionHandler(storage: $storage, name: 'X');
        $handler->set('a', 1);
        $this->expectException(\ErrorException::class);
        $handler->commit();
    }

    // Through SessionRuntime

    #[RunInSeparateProcess]
    public function testStartRegistersItselfAndUsesItsStorage(): void
    {
        $storage = new RecordingStorage();
        $handler = new SessionHandler(storage: $storage, name: 'X');
        $_COOKIE['X'] = 'xsessionid1';
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $handler);
        $this->assertSame('X', session_name());
        $this->assertSame('xsessionid1', session_id());
        $this->assertContains('read', $storage->calls);
        $handler->set('a', 1);
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame('a|i:1;', $storage->data['xsessionid1']);
    }
    #[RunInSeparateProcess]
    public function testSwitchingStoresAndBack(): void
    {
        $app = new SessionHandler();
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'appsessionid1';
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $app->set('a', 1);

        // Registering a route handler leaves the app session live until the route starts
        $storage = new RecordingStorage();
        $route = new SessionHandler(storage: $storage, name: 'X');
        $_COOKIE['X'] = 'xsessionid1';
        SessionRuntime::setHandler(SessionRuntimeLevel::ROUTE, $route);
        $this->assertSame($app, self::getCurrentSessionHandler());
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE);
        $this->assertSame('xsessionid1', session_id(), 'the route session reads its own cookie, not the app id');
        $this->assertNull($route->get('a'), 'app data is not visible to the route session');
        $route->set('b', 2);

        // Releasing the route resumes the app session
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertSame($app, self::getCurrentSessionHandler());
        $this->assertSame(Config::SESSION_COOKIE_NAME, session_name());
        $this->assertSame('appsessionid1', session_id());
        $this->assertSame(1, $app->get('a'), 'native storage is used again after a custom store');
        $this->assertNull($app->get('b'));
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);

        $this->assertSame('b|i:2;', $storage->data['xsessionid1']);
        $this->assertTrue(file_exists("{$this->savePath}/sess_appsessionid1"), 'the app session is in the native files store');
    }
    #[RunInSeparateProcess]
    public function testStartedTellsWhoseSessionIsLive(): void
    {
        $app = new SessionHandler();
        $route = new SessionHandler(name: 'X');
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $this->assertTrue($app->started);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, $route);
        $this->assertFalse($app->started);
        $this->assertTrue($route->started);
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertTrue($app->started);
        $this->assertFalse($route->started);
    }
    #[RunInSeparateProcess]
    public function testReopeningOnAFirstVisitKeepsTheSameSession(): void
    {
        // No cookie: PHP creates a new id on the first start
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $firstId = session_id();
        $app->set('a', 1);
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        // e.g. reading the session in AFTER_PROCESS_REQUEST, after Core has closed it
        $this->assertSame(1, $app->get('a'));
        $this->assertSame($firstId, session_id());
    }
    #[RunInSeparateProcess]
    public function testReopeningAfterRegenerateKeepsTheNewId(): void
    {
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'appsessionid1';
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $app->set('a', 1);
        $this->assertTrue($app->regenerate(true));
        $newId = session_id();
        $this->assertNotSame('appsessionid1', $newId);
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        SessionRuntime::startSession(SessionRuntimeLevel::APP);
        $this->assertSame($newId, session_id(), 'the rotated id is not undone');
        $this->assertSame(1, $app->get('a'));
    }
    #[RunInSeparateProcess]
    public function testRouteCookieParametersDoNotLeakIntoTheAppSession(): void
    {
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'appsessionid1';
        SessionRuntime::startSession(SessionRuntimeLevel::APP, new SessionHandler(parameters: ['path' => '/site', 'lifetime' => 600]));
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new SessionHandler(name: 'X', parameters: ['path' => '/api', 'lifetime' => 0]));
        $this->assertSame('/api', session_get_cookie_params()['path']);
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertSame('/site', session_get_cookie_params()['path']);
        $this->assertSame(600, session_get_cookie_params()['lifetime']);
    }
    #[RunInSeparateProcess]
    public function testSessionsWorkWhenPhpIniDisablesCookies(): void
    {
        // PHP refuses cookie parameters when cookies are disabled: the handler must not set them
        $this->failOnWarnings();
        ini_set('session.use_cookies', '0');
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $app->set('a', 1);
        $appId = session_id();

        // As PHP does natively, a session without cookies does not take its id from one
        $storage = new PlainStorage();
        $storage->data['xsessionid1'] = 'secret|s:10:"route data";';
        $_COOKIE['X'] = 'xsessionid1';
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new SessionHandler(storage: $storage, name: 'X'));
        $this->assertNotSame('xsessionid1', session_id());
        $this->assertSame([], $_SESSION);

        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertSame($appId, session_id());
        $this->assertSame(1, $app->get('a'));
    }

    // A kept reference to a handler whose session is not live

    #[RunInSeparateProcess]
    public function testAKeptReferenceCannotUseItsSessionWhileAnotherIsLive(): void
    {
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'appsessionid1';
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $storage = new RecordingStorage();
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new SessionHandler(storage: $storage, name: 'X'));
        $calls = [
            'set' => fn() => $app->set('a', 2),
            'get' => fn() => $app->get('a'),
            'regenerate' => fn() => $app->regenerate(),
            'reset' => fn() => $app->reset(),
        ];
        $refused = [];
        foreach ($calls as $method => $call) {
            try {
                $call();
            } catch (LogicException) {
                $refused[] = $method;
            }
        }
        $this->assertSame(array_keys($calls), $refused, 'the app handler cannot start while the route session is live');
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertStringNotContainsString('a|', implode('', $storage->data), 'nothing from the app handler reached the route store');
    }
    #[RunInSeparateProcess]
    public function testAKeptReferenceInASessionlessScopeOpensItsOwnSession(): void
    {
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'appsessionid1';
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $app->set('a', 1);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new NullSessionHandler());
        $this->assertSame(1, $app->get('a'));
        $app->set('b', 2);
        // Leaving the scope keeps the app session that is already live, with its data
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertSame(SessionRuntimeLevel::APP, SessionRuntime::getCurrentLevel());
        $this->assertSame(['a' => 1, 'b' => 2], $app->get());
    }

    // Strict mode and id validation

    #[RunInSeparateProcess]
    public function testStrictModeLeavesNoOrphanRecords(): void
    {
        ini_set('session.use_strict_mode', '1');
        $_COOKIE[Config::SESSION_COOKIE_NAME] = 'bogusid1';
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $appId = session_id();
        $this->assertNotSame('bogusid1', $appId, 'an unknown id is rejected');
        $app->set('a', 1);
        // A route session without its own cookie yet
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new SessionHandler(name: 'X'));
        $routeId = session_id();
        $this->assertNotSame($appId, $routeId);
        $_SESSION['b'] = 2;
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertSame($appId, session_id());
        $this->assertSame(1, $app->get('a'));
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        $files = array_values(array_diff(scandir($this->savePath), ['.', '..']));
        sort($files);
        $expected = ["sess_{$appId}", "sess_{$routeId}"];
        sort($expected);
        $this->assertSame($expected, $files, 'only the two real sessions are stored');
    }
    #[RunInSeparateProcess]
    public function testAFailedReadDuringValidationDoesNotDeleteTheSession(): void
    {
        ini_set('session.use_strict_mode', '1');
        $storage = new FlakyStorage();
        $storage->data['existingid1'] = 'a|i:1;';
        $storage->failingReads = 1;
        $_COOKIE['X'] = 'existingid1';
        $handler = new SessionHandler(storage: $storage, name: 'X');
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $handler);
        $this->assertArrayHasKey('existingid1', $storage->data, 'the record is not deleted');
        $this->assertSame('existingid1', session_id(), 'the id is kept');
        $this->assertSame(1, $handler->get('a'));
    }
    #[RunInSeparateProcess]
    public function testStrictModeKeepsTheIdOfAnEmptySessionWhenReopening(): void
    {
        ini_set('session.use_strict_mode', '1');
        $app = new SessionHandler();
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        $id = session_id();
        SessionRuntime::closeSession(SessionRuntimeLevel::APP); // nothing was stored
        SessionRuntime::startSession(SessionRuntimeLevel::APP);
        $this->assertSame($id, session_id());
    }
}
