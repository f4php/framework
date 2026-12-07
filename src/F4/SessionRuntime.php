<?php

declare(strict_types=1);

namespace F4;

use Closure;
use LogicException;
use Throwable;

use F4\Core\Exception\SessionRuntimeException;
use F4\Core\SessionHandlerInterface;

use function array_pop;
use function end;
use function in_array;
use function session_abort;
use function session_status;

/**
 * Selects the handler for the current scope and owns transitions between sessions.
 *
 * A failed transition affects only its own scope: the runtime drops the failed session, restores
 * the session below and throws a SessionRuntimeException, which enclosing scopes handle like any
 * other error.
 */
class SessionRuntime
{
    /**
     * @var array<int, SessionHandlerInterface>
     */
    protected static array $sessionHandlers = [];
    /**
     * Levels whose sessions were started, in ascending order. The last one owns PHP's live session,
     * the others are saved and suspended until it closes.
     *
     * @var list<SessionRuntimeLevel>
     */
    private static array $sessionStack = [];

    /** Registers a handler at a free level. */
    public static function setHandler(SessionRuntimeLevel $level, SessionHandlerInterface $handler): void
    {
        if (isset(static::$sessionHandlers[$level->value])) {
            throw new LogicException(message: "A session handler is already registered at the {$level->name} level");
        }
        static::$sessionHandlers[$level->value] = $handler;
    }

    /**
     * Unregisters the handler at this level, closing its session first if it is open and $close
     * allows it. The handler is unregistered even if closing fails.
     */
    public static function releaseHandler(SessionRuntimeLevel $level, bool $close = true): void
    {
        $open = in_array($level, self::$sessionStack, strict: true)
            || ($level === (self::getCurrentLevel() ?? SessionRuntimeLevel::APP) && self::hasOpenSession());
        if ($open && (!$close || $level !== (self::getCurrentLevel() ?? SessionRuntimeLevel::APP))) {
            throw new LogicException(message: "Close the {$level->name} session before releasing its handler");
        }
        try {
            if ($open) {
                static::closeSession($level);
            }
        } finally {
            unset(static::$sessionHandlers[$level->value]);
            // closeSession() leaves the app's data readable after routing. Once the app handler is gone, drop it.
            if ($level === SessionRuntimeLevel::APP && self::$sessionStack === []) {
                $_SESSION = [];
            }
        }
    }

    public static function getHandler(SessionRuntimeLevel $level): ?SessionHandlerInterface
    {
        return static::$sessionHandlers[$level->value] ?? null;
    }

    /** Returns the top level on the session stack, or null when the stack is empty. */
    public static function getCurrentLevel(): ?SessionRuntimeLevel
    {
        return end(self::$sessionStack) ?: null;
    }

    /**
     * Starts the session at this level, registering $handler there first if one is given.
     * The open session below is saved and suspended until this one closes.
     *
     * If saving or starting fails, this level is left as it was: not started, and $handler not
     * registered. The session below is restored from its store.
     */
    public static function startSession(SessionRuntimeLevel $level, ?SessionHandlerInterface $handler = null): void
    {
        $current = self::getCurrentLevel();
        if ($current !== null && $current->value >= $level->value) {
            throw new LogicException(message: "A session is already started at the {$current->name} level");
        }
        if ($handler !== null) {
            static::setHandler($level, $handler);
        }
        $levelHandler = static::getHandler($level)
            ?? throw new LogicException(message: "No session handler is registered at the {$level->name} level");
        try {
            if ($current !== null) {
                self::requireSuccess(static::$sessionHandlers[$current->value]->commit(...), 'Failed to save the session');
            }
            // PHP keeps the departing session's data in memory after a close.
            $_SESSION = [];
            self::$sessionStack[] = $level;
            self::requireSuccess($levelHandler->start(...), 'Failed to start the session');
        } catch (SessionRuntimeException $exception) {
            if (self::getCurrentLevel() === $level) {
                array_pop(self::$sessionStack);
            }
            if ($handler !== null) {
                unset(static::$sessionHandlers[$level->value]);
            }
            self::restoreCurrentSession();
            throw $exception;
        }
    }

    /**
     * Saves the selected session at this level and reopens the one below it, if any.
     *
     * The level is closed even if saving fails: its unsaved changes are dropped and the session
     * below is restored. If the session below fails to reopen, it stays closed and its handler
     * may start it again on first use.
     */
    public static function closeSession(SessionRuntimeLevel $level): void
    {
        if (($handler = static::getHandler($level)) === null || !self::hasOpenSession()) {
            return;
        }
        if ((self::getCurrentLevel() ?? SessionRuntimeLevel::APP) !== $level) {
            throw new LogicException(message: "The {$level->name} session is not selected");
        }
        try {
            self::requireSuccess($handler->commit(...), 'Failed to save the session');
        } catch (SessionRuntimeException $exception) {
            array_pop(self::$sessionStack);
            self::restoreCurrentSession();
            throw $exception;
        }
        array_pop(self::$sessionStack);
        if (session_status() === PHP_SESSION_ACTIVE) {
            // The scope had no PHP session of its own (a NullSessionHandler), and a handler below
            // opened its session during the scope. It is live already, with its data.
            return;
        }
        // The app's data stays readable after routing; a scope's data must not leak into the level below.
        if ($level !== SessionRuntimeLevel::APP) {
            $_SESSION = [];
        }
        if (($previous = self::getCurrentLevel()) !== null) {
            try {
                self::requireSuccess(static::$sessionHandlers[$previous->value]->start(...), 'Failed to start the session');
            } catch (SessionRuntimeException $exception) {
                self::dropLiveSession();
                throw $exception;
            }
        }
    }

    /**
     * Runs a session transition, and throws a SessionRuntimeException if it returns false or throws.
     */
    private static function requireSuccess(Closure $operation, string $message): void
    {
        $failure = null;
        try {
            if ($operation()) {
                return;
            }
        } catch (Throwable $failure) {
        }
        throw new SessionRuntimeException(message: $message, code: 500, previous: $failure);
    }

    /**
     * After a failed transition: drops whatever session PHP holds and reopens the selected one
     * from its store. If that fails too, the selected session stays closed.
     */
    private static function restoreCurrentSession(): void
    {
        self::dropLiveSession();
        if (($current = self::getCurrentLevel()) === null) {
            return;
        }
        try {
            if (static::$sessionHandlers[$current->value]->start()) {
                return;
            }
        } catch (Throwable) {
            // The original failure is the one reported.
        }
        self::dropLiveSession();
    }

    /** Discards PHP's live session without saving it, and its data in memory. */
    private static function dropLiveSession(): void
    {
        try {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_abort();
            }
        } catch (Throwable) {
            // The original failure is the one reported.
        } finally {
            $_SESSION = [];
        }
    }

    /**
     * Whether a session is open: one started here, or one opened outside the stack, such as the app
     * session that its handler reopens by itself when it is used after routing.
     */
    private static function hasOpenSession(): bool
    {
        return self::$sessionStack !== [] || session_status() === PHP_SESSION_ACTIVE;
    }
}
