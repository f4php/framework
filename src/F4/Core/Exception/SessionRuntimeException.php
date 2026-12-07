<?php

declare(strict_types=1);

namespace F4\Core\Exception;

use RuntimeException;

/**
 * A session failure that must escape routing and abort the request.
 */
final class SessionRuntimeException extends RuntimeException
{
}
