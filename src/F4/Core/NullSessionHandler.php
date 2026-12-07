<?php

declare(strict_types=1);

namespace F4\Core;

use F4\Core\SessionHandlerInterface;

/**
 * A session handler that does nothing: it never calls PHP's session functions, sends no cookie,
 * loads nothing and persists nothing. Use it to make an app, route group or route sessionless.
 */
class NullSessionHandler implements SessionHandlerInterface
{
    // Session control

    public function start(array $options = []): bool
    {
        $_SESSION = [];
        return true;
    }
    public function commit(): bool
    {
        return true;
    }
    public function get(?string $key = null): mixed
    {
        return match ($key === null) {
            true => [],
            default => null,
        };
    }
    public function set(string $key, mixed $value): mixed
    {
        return $value;
    }
    public function regenerate(bool $deleteOldSession = false): bool
    {
        return true;
    }
    public function reset(): bool
    {
        return true;
    }
    public function getName(): string
    {
        return '';
    }
    public function setName(string $name): bool
    {
        return true;
    }
    public function getParameters(): array
    {
        return [];
    }
    public function setParameters(array $parameters): bool
    {
        return true;
    }

    // Storage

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
        return '';
    }
    public function write(string $id, string $data): bool
    {
        return true;
    }
    public function destroy(string $id): bool
    {
        return true;
    }
    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }
    public function create_sid(): string
    {
        return '';
    }
    public function validateId(string $id): bool
    {
        return false;
    }
    public function updateTimestamp(string $id, string $data): bool
    {
        return true;
    }
}
