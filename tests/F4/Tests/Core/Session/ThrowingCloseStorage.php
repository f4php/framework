<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use RuntimeException;

/**
 * An in-memory store whose close() throws, as a failing storage backend might.
 */
class ThrowingCloseStorage extends RecordingStorage
{
    public function close(): bool
    {
        parent::close();
        throw new RuntimeException('store failed to close');
    }
}
