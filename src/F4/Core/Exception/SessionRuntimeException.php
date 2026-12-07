<?php

declare(strict_types=1);

namespace F4\Core\Exception;

use RuntimeException;

/**
 * A failed switch between sessions: a session could not be started, saved or reopened.
 * By the time it is thrown, the runtime has dropped the failed session and restored the one
 * below, so enclosing scopes can handle it like any other error.
 */
final class SessionRuntimeException extends RuntimeException
{
}
