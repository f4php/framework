<?php

declare(strict_types=1);

namespace F4\Core\Validator;

use Attribute;
use InvalidArgumentException;
use F4\Core\Validator\ValidationContextInterface;
use F4\Core\Validator\ValidationFailedException;
use F4\Core\Validator\ValidatorAttributeInterface;

use function filter_var;
use function is_int;
use function is_string;

#[Attribute(Attribute::TARGET_PARAMETER)]
class IsDivisibleBy implements ValidatorAttributeInterface
{
    use CanDescribeInputTrait;

    public function __construct(protected readonly int $target)
    {
        if ($target === 0) {
            throw new InvalidArgumentException(message: 'Divisor must not be zero');
        }
    }
    public function getFilteredValue(mixed $value, ValidationContextInterface $context): mixed
    {
        // only integers and strings that hold an integer: "1.5" % 3 would lose precision
        $integer = match (true) {
            is_int(value: $value) => $value,
            is_string(value: $value) => filter_var(value: $value, filter: FILTER_VALIDATE_INT),
            default => false,
        };
        return match ($integer !== false && $integer % $this->target === 0) {
            false => throw new ValidationFailedException(message: "{$this->describeInput($value)} is not divisible by {$this->target}")
                ->withContext($context),
            default => $value
        };
    }
}