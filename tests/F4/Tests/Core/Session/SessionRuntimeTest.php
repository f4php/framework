<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ArrayObject;

use PHPUnit\Framework\TestCase;

use F4\SessionRuntime;
use F4\SessionRuntimeLevel;

final class SessionRuntimeTest extends TestCase
{
    protected function setUp(): void
    {
        SessionRuntime::reset();
    }
    protected function tearDown(): void
    {
        SessionRuntime::reset();
    }
    public function testEmptyRuntime(): void
    {
        $this->assertNull(SessionRuntime::current());
        $this->assertFalse(SessionRuntime::start());
        $this->assertTrue(SessionRuntime::close());
    }
    public function testCurrentIsTheMostSpecificFilledLevel(): void
    {
        $log = new ArrayObject();
        $app = new RecordingSessionHandler('app', $log);
        $route = new RecordingSessionHandler('route', $log);
        // Filled out of order, with the middle level left empty
        SessionRuntime::set(SessionRuntimeLevel::ROUTE, $route);
        SessionRuntime::set(SessionRuntimeLevel::APP, $app);
        $this->assertSame($route, SessionRuntime::current());
        $this->assertNull(SessionRuntime::get(SessionRuntimeLevel::ROUTE_GROUP));
        $this->assertSame($app, SessionRuntime::get(SessionRuntimeLevel::APP));
        SessionRuntime::set(SessionRuntimeLevel::ROUTE, null);
        $this->assertSame($app, SessionRuntime::current());
        $this->assertNull(SessionRuntime::get(SessionRuntimeLevel::ROUTE));
    }
    public function testStartAndCloseDelegateToCurrent(): void
    {
        $log = new ArrayObject();
        SessionRuntime::set(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', $log));
        SessionRuntime::set(SessionRuntimeLevel::ROUTE_GROUP, new RecordingSessionHandler('group', $log));
        $this->assertTrue(SessionRuntime::start());
        $this->assertTrue(SessionRuntime::close());
        $this->assertSame(['group.start', 'group.commit'], $log->getArrayCopy());
    }
    public function testReset(): void
    {
        SessionRuntime::set(SessionRuntimeLevel::APP, new RecordingSessionHandler('app', new ArrayObject()));
        SessionRuntime::reset();
        $this->assertNull(SessionRuntime::current());
    }
}
