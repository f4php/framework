<?php

declare(strict_types=1);

namespace F4\Core;

use SessionHandlerInterface as PhpSessionHandlerInterface;
use SessionIdInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * An F4 session handler is a PHP save handler (open, read, write, ...) that also carries
 * its own cookie name, cookie parameters and start options, and can start and commit itself.
 *
 * It also covers create_sid(), validateId() and updateTimestamp(): PHP 8.6 deprecates registering
 * handler objects without them, and PHP 9 will require them.
 */
interface SessionHandlerInterface extends PhpSessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface
{
    public function commit(): bool;
    public function get(?string $key = null): mixed;
    public function getName(): string;
    public function getParameters(): array;
    public function regenerate(bool $deleteOldSession = false): bool;
    public function reset(): bool;
    public function set(string $key, mixed $value): mixed;
    public function setName(string $name): bool;
    public function setParameters(array $parameters): bool;
    public function start(array $options = []): bool;
}
