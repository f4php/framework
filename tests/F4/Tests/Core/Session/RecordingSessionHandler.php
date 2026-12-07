<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use F4\Core\NullSessionHandler;

/**
 * A session handler that never touches PHP's session, and logs start() and commit() calls
 * into a shared log, so tests can check how SessionRuntime is orchestrated.
 */
class RecordingSessionHandler extends NullSessionHandler
{
    public function __construct(public string $label, public \ArrayObject $log) {}

    public function start(array $options = []): bool
    {
        $this->log[] = "{$this->label}.start";
        return true;
    }
    public function commit(): bool
    {
        $this->log[] = "{$this->label}.commit";
        return true;
    }
}
