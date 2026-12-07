<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use RuntimeException;

use F4\Core\SessionHandler;

/**
 * A real session handler whose commit() fails before closing PHP's session,
 * by returning false or by throwing.
 */
class FailingCommitSessionHandler extends SessionHandler
{
    public string $failCommit = 'false'; // 'false' or 'throw'

    public function commit(): bool
    {
        return match ($this->failCommit) {
            'throw' => throw new RuntimeException('commit failed'),
            default => false,
        };
    }
}
