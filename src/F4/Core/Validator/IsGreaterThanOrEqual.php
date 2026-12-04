<?php

declare(strict_types=1);

namespace F4\Core\Validator;

use Attribute;
use F4\Core\Validator\ValidationContextInterface;
use F4\Core\Validator\ValidationFailedException;
use F4\Core\Validator\ValidatorAttributeInterface;

use function is_numeric;

#[Attribute(Attribute::TARGET_PARAMETER)]
class IsGreaterThanOrEqual implements ValidatorAttributeInterface
{
    use CanDescribeInputTrait;

    public function __construct(protected readonly int $target) {}
    public function getFilteredValue(mixed $value, ValidationContextInterface $context): mixed
    {
        return match (is_numeric(value: $value) && ($value >= $this->target)) {
            false => throw new ValidationFailedException(message: "{$this->describeInput($value)} is not greater than or equal to {$this->target}")
                ->withContext($context),
            default => $value
        };
    }
}