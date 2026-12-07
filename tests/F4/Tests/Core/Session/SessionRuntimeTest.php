<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ArrayObject;
use LogicException;
use RuntimeException;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use F4\SessionRuntime;
use F4\SessionRuntimeLevel;
use F4\Core\Exception\SessionRuntimeException;

/**
 * SessionRuntime's bookkeeping, with handlers that never touch PHP's session.
 */
final class SessionRuntimeTest extends TestCase
{
    use ResetsSessionRuntime;

    protected function setUp(): void
    {
        $this->resetSessionRuntime();
    }
    protected function tearDown(): void
    {
        $this->resetSessionRuntime();
    }
    public function testEmptyRuntime(): void
    {
        $this->assertNull(self::getCurrentSessionHandler());
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        $this->assertNull(SessionRuntime::getCurrentLevel());
    }
    public static function sessionLevels(): iterable
    {
        foreach (SessionRuntimeLevel::cases() as $level) {
            yield $level->name => [$level];
        }
    }
    #[DataProvider('sessionLevels')]
    public function testSetHandlerRejectsAnExistingRegistration(SessionRuntimeLevel $level): void
    {
        $handler = new RecordingSessionHandler('original', new ArrayObject());
        SessionRuntime::setHandler($level, $handler);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("A session handler is already registered at the {$level->name} level");
        try {
            SessionRuntime::setHandler($level, new RecordingSessionHandler('replacement', new ArrayObject()));
        } finally {
            $this->assertSame($handler, SessionRuntime::getHandler($level));
        }
    }
    public function testRegistrationsLeaveTheCurrentLevelUnsetUntilAStart(): void
    {
        $log = new ArrayObject();
        $app = new RecordingSessionHandler('app', $log);
        $route = new RecordingSessionHandler('route', $log);
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, $app);
        SessionRuntime::setHandler(SessionRuntimeLevel::ROUTE, $route);
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE_GROUP));
        $this->assertNull(SessionRuntime::getCurrentLevel());
        SessionRuntime::startSession(SessionRuntimeLevel::APP);
        $this->assertSame(SessionRuntimeLevel::APP, SessionRuntime::getCurrentLevel());
        $this->assertSame($route, SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
        SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
        $this->assertNull(SessionRuntime::getCurrentLevel());
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
    }
    public function testStartAndCloseUseTheSelectedLevel(): void
    {
        $log = new ArrayObject();
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', $log));
        SessionRuntime::setHandler(SessionRuntimeLevel::ROUTE_GROUP, new RecordingSessionHandler('group', $log));
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE_GROUP);
        $this->assertSame(SessionRuntimeLevel::ROUTE_GROUP, SessionRuntime::getCurrentLevel());
        SessionRuntime::closeSession(SessionRuntimeLevel::ROUTE_GROUP);
        $this->assertNull(SessionRuntime::getCurrentLevel());
        $this->assertSame(['group.start', 'group.commit'], $log->getArrayCopy());
    }
    public function testStartSessionRegistersTheSuppliedHandler(): void
    {
        $log = new ArrayObject();
        $route = new RecordingSessionHandler('route', $log);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', $log));
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, $route);
        $this->assertSame($route, self::getCurrentSessionHandler());
        $this->assertSame(['app.start', 'app.commit', 'route.start'], $log->getArrayCopy());
    }
    public function testStartSessionDoesNotInheritAnUnregisteredLevel(): void
    {
        $log = new ArrayObject();
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', $log));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No session handler is registered at the ROUTE level');
        try {
            SessionRuntime::startSession(SessionRuntimeLevel::ROUTE);
        } finally {
            $this->assertSame([], $log->getArrayCopy());
        }
    }
    public static function levelsAtOrBelowTheCurrentOne(): iterable
    {
        yield 'the same level' => [SessionRuntimeLevel::ROUTE];
        yield 'a level below' => [SessionRuntimeLevel::APP];
    }
    #[DataProvider('levelsAtOrBelowTheCurrentOne')]
    public function testStartSessionRejectsALevelAtOrBelowTheCurrentOne(SessionRuntimeLevel $level): void
    {
        $log = new ArrayObject();
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', $log));
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new RecordingSessionHandler('route', $log));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A session is already started at the ROUTE level');
        try {
            SessionRuntime::startSession($level);
        } finally {
            $this->assertSame(SessionRuntimeLevel::ROUTE, SessionRuntime::getCurrentLevel());
            $this->assertSame(['route.start'], $log->getArrayCopy());
        }
    }
    public function testCloseSessionRejectsALevelThatIsNotSelected(): void
    {
        $log = new ArrayObject();
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', $log));
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new RecordingSessionHandler('route', $log));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The APP session is not selected');
        try {
            SessionRuntime::closeSession(SessionRuntimeLevel::APP);
        } finally {
            $this->assertSame(['route.start'], $log->getArrayCopy());
        }
    }
    public function testReleaseHandlerCanRequireClosingTheSessionFirst(): void
    {
        $app = new RecordingSessionHandler('app', new ArrayObject());
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Close the APP session before releasing its handler');
        try {
            SessionRuntime::releaseHandler(SessionRuntimeLevel::APP, close: false);
        } finally {
            $this->assertSame($app, SessionRuntime::getHandler(SessionRuntimeLevel::APP));
        }
    }
    public function testReleaseHandlerRejectsASuspendedLevel(): void
    {
        $app = new RecordingSessionHandler('app', new ArrayObject());
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new RecordingSessionHandler('route', new ArrayObject()));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Close the APP session before releasing its handler');
        try {
            SessionRuntime::releaseHandler(SessionRuntimeLevel::APP);
        } finally {
            $this->assertSame($app, SessionRuntime::getHandler(SessionRuntimeLevel::APP));
        }
    }
    public function testReleaseHandlerClosesItsSessionAndResumesThePreviousOne(): void
    {
        $log = new ArrayObject();
        $app = new RecordingSessionHandler('app', $log);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new RecordingSessionHandler('route', $log));

        SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);

        $this->assertSame($app, self::getCurrentSessionHandler());
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
        $this->assertSame(['app.start', 'app.commit', 'route.start', 'route.commit', 'app.start'], $log->getArrayCopy());
    }

    // Failed transitions affect only their own scope

    public static function failureModes(): iterable
    {
        yield 'returns false' => ['false'];
        yield 'throws' => ['throw'];
    }
    private function assertFailure(SessionRuntimeException $exception, string $message, string $mode): void
    {
        $this->assertSame($message, $exception->getMessage());
        match ($mode) {
            'throw' => $this->assertInstanceOf(RuntimeException::class, $exception->getPrevious()),
            default => $this->assertNull($exception->getPrevious()),
        };
    }
    #[DataProvider('failureModes')]
    public function testAFailedStartLeavesNoTraceOfTheLevelAndRestoresTheOneBelow(string $mode): void
    {
        $log = new ArrayObject();
        $app = new RecordingSessionHandler('app', $log);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        try {
            SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new FailingSessionHandler('route', $log, failStart: $mode));
            $this->fail('The failed start should throw');
        } catch (SessionRuntimeException $exception) {
            $this->assertFailure($exception, 'Failed to start the session', $mode);
        }
        $this->assertSame($app, self::getCurrentSessionHandler());
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
        $this->assertSame(['app.start', 'app.commit', 'route.start', 'app.start'], $log->getArrayCopy());
    }
    public function testAFailedStartKeepsAHandlerThatWasRegisteredBefore(): void
    {
        $log = new ArrayObject();
        $app = new FailingSessionHandler('app', $log, failStart: 'false');
        SessionRuntime::setHandler(SessionRuntimeLevel::APP, $app);
        try {
            SessionRuntime::startSession(SessionRuntimeLevel::APP);
            $this->fail('The failed start should throw');
        } catch (SessionRuntimeException) {
        }
        $this->assertNull(SessionRuntime::getCurrentLevel());
        $this->assertSame($app, SessionRuntime::getHandler(SessionRuntimeLevel::APP));
    }
    #[DataProvider('failureModes')]
    public function testAFailedSaveBeforeASwitchKeepsTheNewLevelFromStarting(string $mode): void
    {
        $log = new ArrayObject();
        $app = new FailingSessionHandler('app', $log, failCommit: $mode);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        try {
            SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new RecordingSessionHandler('route', $log));
            $this->fail('The failed save should throw');
        } catch (SessionRuntimeException $exception) {
            $this->assertFailure($exception, 'Failed to save the session', $mode);
        }
        $this->assertSame($app, self::getCurrentSessionHandler());
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
        // The app session is reopened from its store; the route never starts
        $this->assertSame(['app.start', 'app.commit', 'app.start'], $log->getArrayCopy());
    }
    #[DataProvider('failureModes')]
    public function testAFailedSaveOnCloseStillClosesTheLevelAndRestoresTheOneBelow(string $mode): void
    {
        $log = new ArrayObject();
        $app = new RecordingSessionHandler('app', $log);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new FailingSessionHandler('route', $log, failCommit: $mode));
        try {
            SessionRuntime::closeSession(SessionRuntimeLevel::ROUTE);
            $this->fail('The failed save should throw');
        } catch (SessionRuntimeException $exception) {
            $this->assertFailure($exception, 'Failed to save the session', $mode);
        }
        $this->assertSame($app, self::getCurrentSessionHandler());
        $this->assertSame(['app.start', 'app.commit', 'route.start', 'route.commit', 'app.start'], $log->getArrayCopy());
    }
    #[DataProvider('failureModes')]
    public function testAFailedReopenLeavesTheLevelBelowSelected(string $mode): void
    {
        $log = new ArrayObject();
        $app = new FailingSessionHandler('app', $log);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new RecordingSessionHandler('route', $log));
        $app->failStart = $mode;
        try {
            SessionRuntime::closeSession(SessionRuntimeLevel::ROUTE);
            $this->fail('The failed reopen should throw');
        } catch (SessionRuntimeException $exception) {
            $this->assertFailure($exception, 'Failed to start the session', $mode);
        }
        $this->assertSame($app, self::getCurrentSessionHandler());
    }
    public function testReleaseHandlerUnregistersTheHandlerEvenIfClosingFails(): void
    {
        $log = new ArrayObject();
        $app = new RecordingSessionHandler('app', $log);
        SessionRuntime::startSession(SessionRuntimeLevel::APP, $app);
        SessionRuntime::startSession(SessionRuntimeLevel::ROUTE, new FailingSessionHandler('route', $log, failCommit: 'false'));
        try {
            SessionRuntime::releaseHandler(SessionRuntimeLevel::ROUTE);
            $this->fail('The failed save should throw');
        } catch (SessionRuntimeException) {
        }
        $this->assertNull(SessionRuntime::getHandler(SessionRuntimeLevel::ROUTE));
        $this->assertSame($app, self::getCurrentSessionHandler());
    }
}
