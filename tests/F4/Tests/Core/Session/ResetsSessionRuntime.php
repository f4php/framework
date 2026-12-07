<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ReflectionProperty;

use F4\Core\SessionHandlerInterface;
use F4\SessionRuntime;

trait ResetsSessionRuntime
{
    private static function getCurrentSessionHandler(): ?SessionHandlerInterface
    {
        $level = SessionRuntime::getCurrentLevel();
        return $level === null ? null : SessionRuntime::getHandler($level);
    }

    /**
     * Clears the runtime's process-wide state and drops PHP's session without saving it, so that
     * a test never sees what an earlier one left behind, even after a failure mid-switch.
     */
    private function resetSessionRuntime(): void
    {
        new ReflectionProperty(SessionRuntime::class, 'sessionHandlers')->setValue(null, []);
        new ReflectionProperty(SessionRuntime::class, 'sessionStack')->setValue(null, []);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
        }
        $_SESSION = [];
    }
}
