<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use ArrayObject;
use RuntimeException;

/**
 * A recording session handler whose start() or commit() fails, either by returning false or by throwing.
 */
class FailingSessionHandler extends RecordingSessionHandler
{
    public function __construct(
        string $label,
        ArrayObject $log,
        public ?string $failStart = null, // null, 'false' or 'throw'
        public ?string $failCommit = null, // null, 'false' or 'throw'
    ) {
        parent::__construct($label, $log);
    }
    public function start(): bool
    {
        parent::start();
        return match ($this->failStart) {
            'false' => false,
            'throw' => throw new RuntimeException("{$this->label} failed to start"),
            default => true,
        };
    }
    public function commit(): bool
    {
        parent::commit();
        return match ($this->failCommit) {
            'false' => false,
            'throw' => throw new RuntimeException("{$this->label} failed to commit"),
            default => true,
        };
    }
}
