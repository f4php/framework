<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use SessionHandlerInterface;
use SessionIdInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * An in-memory plain PHP save handler that records which methods were called.
 */
class RecordingStorage implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    public array $data = [];
    public array $calls = [];

    public function open(string $path, string $name): bool
    {
        $this->calls[] = 'open';
        return true;
    }
    public function close(): bool
    {
        $this->calls[] = 'close';
        return true;
    }
    public function read(string $id): string|false
    {
        $this->calls[] = 'read';
        return $this->data[$id] ?? '';
    }
    public function write(string $id, string $data): bool
    {
        $this->calls[] = 'write';
        $this->data[$id] = $data;
        return true;
    }
    public function destroy(string $id): bool
    {
        $this->calls[] = 'destroy';
        unset($this->data[$id]);
        return true;
    }
    public function gc(int $max_lifetime): int|false
    {
        $this->calls[] = 'gc';
        return 0;
    }
    public function create_sid(): string
    {
        $this->calls[] = 'create_sid';
        return bin2hex(random_bytes(16));
    }
    public function validateId(string $id): bool
    {
        $this->calls[] = 'validateId';
        return isset($this->data[$id]);
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        $this->calls[] = 'updateTimestamp';
        return true;
    }
}
