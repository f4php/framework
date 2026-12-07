<?php

declare(strict_types=1);

namespace F4\Core;

use SessionHandlerInterface as PhpSessionHandlerInterface;
use SessionIdInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * An F4 session handler is a PHP save handler (open, read, write, ...) that also carries
 * its own cookie name and cookie parameters, and can start and commit itself.
 *
 * start() and commit() must report failures by returning false or throwing. When SessionRuntime
 * switches sessions, it reports either as a SessionRuntimeException.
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
    public function start(): bool;
}
