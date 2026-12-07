<?php

declare(strict_types=1);

namespace F4;

use F4\Core\SessionHandlerInterface;
use F4\SessionRuntimeLevel;

use function krsort;

/**
 * PHP has exactly one global session at a time. SessionRuntime is the process-wide registry
 * that holds at most one session handler per level; the handler at the most specific filled
 * level owns the live session. Callers (Core, Router, RouteGroup) orchestrate it explicitly.
 */
class SessionRuntime
{
    /**
     * @var array<int, SessionHandlerInterface>
     */
    protected static array $sessionHandlers = [];

    public static function set(SessionRuntimeLevel $level, ?SessionHandlerInterface $handler): void
    {
        if ($handler === null) {
            unset(static::$sessionHandlers[$level->value]);
            return;
        }
        static::$sessionHandlers[$level->value] = $handler;
        krsort(static::$sessionHandlers);
    }
    public static function get(SessionRuntimeLevel $level): ?SessionHandlerInterface
    {
        return static::$sessionHandlers[$level->value] ?? null;
    }
    /**
     * The handler at the most specific filled level, i.e. the one that owns the live session.
     */
    public static function current(): ?SessionHandlerInterface
    {
        foreach (static::$sessionHandlers as $handler) {
            return $handler;
        }
        return null;
    }
    public static function start(): bool
    {
        return static::current()?->start() ?? false;
    }
    public static function close(): bool
    {
        return static::current()?->commit() ?? true;
    }
    /**
     * @internal for tests
     */
    public static function reset(): void
    {
        static::$sessionHandlers = [];
    }
}
