<?php

declare(strict_types=1);

namespace F4\Core;

use InvalidArgumentException;
use SessionHandlerInterface as PhpSessionHandlerInterface;

use F4\Core\NullSessionHandler;
use F4\Core\SessionHandler;
use F4\Core\SessionHandlerInterface;

use function is_a;
use function is_string;

trait SessionHandlerAwareTrait
{
    /**
     * null means "not set": the session of the level below is inherited.
     */
    protected ?SessionHandlerInterface $sessionHandler = null;

    /**
     * Accepts a class name, an instance, or null (sessionless, same as NullSessionHandler).
     * A plain \SessionHandlerInterface (e.g. a third-party store) is wrapped in SessionHandler.
     */
    public function setSessionHandler(PhpSessionHandlerInterface|string|null $sessionHandler): static
    {
        if (isset($this->sessionHandler)) {
            throw new InvalidArgumentException(message: 'Session handler already set');
        }
        if ($sessionHandler === null) {
            $sessionHandler = new NullSessionHandler();
        } elseif (is_string($sessionHandler)) {
            $sessionHandler = match (is_a(object_or_class: $sessionHandler, class: PhpSessionHandlerInterface::class, allow_string: true)) {
                true => new $sessionHandler(),
                default => throw new InvalidArgumentException(message: "{$sessionHandler} is not a session handler class"),
            };
        }
        $this->sessionHandler = match ($sessionHandler instanceof SessionHandlerInterface) {
            true => $sessionHandler,
            default => new SessionHandler(storage: $sessionHandler),
        };
        return $this;
    }
    public function getSessionHandler(): ?SessionHandlerInterface
    {
        return $this->sessionHandler;
    }
}
