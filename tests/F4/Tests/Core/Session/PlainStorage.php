<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use SessionHandlerInterface;

/**
 * An in-memory store that declares only \SessionHandlerInterface, so F4 generates ids and validates
 * them itself. create_sid(), validateId() and updateTimestamp() exist only because PHP 8.6 warns about
 * handlers without them; F4 does not call them, because the interfaces are not declared.
 */
class PlainStorage implements SessionHandlerInterface
{
    public array $data = [];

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
        throw new \LogicException('F4 must not call create_sid() on a store that does not declare SessionIdInterface');
    }
    public function validateId(string $id): bool
    {
        throw new \LogicException('F4 must not call validateId() on a store that does not declare SessionUpdateTimestampHandlerInterface');
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        throw new \LogicException('F4 must not call updateTimestamp() on a store that does not declare SessionUpdateTimestampHandlerInterface');
    }
}
