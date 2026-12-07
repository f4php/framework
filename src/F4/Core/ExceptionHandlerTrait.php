<?php

declare(strict_types=1);

namespace F4\Core;

use Closure;
use InvalidArgumentException;
use Throwable;

use function is_a;

trait ExceptionHandlerTrait
{
    protected array $exceptionHandlers = [];
    public function addExceptionHandler(string $exceptionClassName, callable $exceptionHandler): static
    {
        if (!is_a(object_or_class: $exceptionClassName, class: Throwable::class, allow_string: true)) {
            throw new InvalidArgumentException(message: "{$exceptionClassName} is not throwable");
        }
        if (isset($this->exceptionHandlers[$exceptionClassName])) {
            throw new InvalidArgumentException(message: "{$exceptionClassName} handler is already set");
        }
        $this->exceptionHandlers[$exceptionClassName] = $exceptionHandler(...);
        return $this;
    }
    /**
     * The handler registered for exactly this exception class, or null.
     */
    public function getExceptionHandler(string $exceptionClass): ?Closure
    {
        return $this->exceptionHandlers[$exceptionClass] ?? null;
    }
    /**
     * Every handler, keyed by the exception class it was registered for, in registration order.
     *
     * @return array<class-string<Throwable>, Closure>
     */
    public function getExceptionHandlers(): array
    {
        return $this->exceptionHandlers;
    }
    public function on(string $exceptionClassName, callable $exceptionHandler): static
    {
        return $this->addExceptionHandler(exceptionClassName: $exceptionClassName, exceptionHandler: $exceptionHandler);
    }
    public function processException(Throwable $exception, ...$arguments): mixed
    {
        foreach ($this->exceptionHandlers as $className => $handler) {
            if ($exception instanceof $className) {
                return ($handler)($exception, ...$arguments);
            }
        }
        throw $exception;
    }
}