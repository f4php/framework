<?php

declare(strict_types=1);

namespace F4\Tests\Core;

use ErrorException;
use PHPUnit\Framework\TestCase;
use F4\SessionRuntime;
use F4\SessionRuntimeLevel;

use function error_reporting;
use function file_get_contents;
use function restore_error_handler;
use function set_error_handler;
use function trigger_error;

final class ErrorHandlerTest extends TestCase
{
    private int $errorReporting;
    private MockCore $core;

    protected function setUp(): void
    {
        $this->errorReporting = error_reporting();
        $this->core = new MockCore();
        set_error_handler($this->core->handleError(...), E_ALL);
    }
    protected function tearDown(): void
    {
        restore_error_handler();
        error_reporting($this->errorReporting);
        SessionRuntime::releaseHandler(SessionRuntimeLevel::APP);
    }
    public function testReportedErrorBecomesErrorException(): void
    {
        error_reporting(E_ALL);
        try {
            trigger_error('reported', E_USER_WARNING);
            $this->fail('Expected an ErrorException');
        } catch (ErrorException $exception) {
            $this->assertSame('reported', $exception->getMessage());
            $this->assertSame(500, $exception->getCode());
            $this->assertSame(E_USER_WARNING, $exception->getSeverity());
        }
    }
    public function testLevelMaskedByErrorReportingIsIgnored(): void
    {
        error_reporting(E_ALL & ~E_USER_DEPRECATED);
        trigger_error('masked', E_USER_DEPRECATED);
        $this->assertFalse($this->core->handleError(E_USER_DEPRECATED, 'masked', __FILE__, __LINE__));
    }
    public function testErrorSilencedWithAtIsIgnored(): void
    {
        error_reporting(E_ALL);
        $this->assertFalse(@file_get_contents(__DIR__ . '/does-not-exist'));
    }
}
