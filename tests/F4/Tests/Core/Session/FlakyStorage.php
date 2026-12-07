<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use SessionHandlerInterface;
use SessionIdInterface;

/**
 * An in-memory store that does not declare SessionUpdateTimestampHandlerInterface, so F4 falls back
 * to its own id validation, and whose read() can fail once, as a transient storage error would.
 *
 * validateId() and updateTimestamp() exist only because PHP 8.6 warns about handlers without them;
 * F4 does not call them, because the interface is not declared.
 */
class FlakyStorage implements SessionHandlerInterface, SessionIdInterface
{
    public array $data = [];
    public int $failingReads = 0;

    public function open(string $path, string $name): bool
    {
        return true;
    }
    public function close(): bool
    {
        return true;
    }
    public function read(string $id): string|false
    {
        if ($this->failingReads > 0) {
            $this->failingReads--;
            return false;
        }
        return $this->data[$id] ?? '';
    }
    public function write(string $id, string $data): bool
    {
        $this->data[$id] = $data;
        return true;
    }
    public function destroy(string $id): bool
    {
        unset($this->data[$id]);
        return true;
    }
    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }
    public function create_sid(): string
    {
        return bin2hex(random_bytes(16));
    }
    public function validateId(string $id): bool
    {
        return isset($this->data[$id]);
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        return true;
    }
}
