<?php

declare(strict_types=1);

namespace F4\Core\Validator;

use Attribute;
use F4\Core\Validator\ValidationContextInterface;
use F4\Core\Validator\ValidationFailedException;
use F4\Core\Validator\ValidatorAttributeInterface;

use function is_int;

#[Attribute(Attribute::TARGET_PARAMETER)]
class IsInt implements ValidatorAttributeInterface
{
    use CanDescribeInputTrait;

    public function __construct() {}
    public function getFilteredValue(mixed $value, ValidationContextInterface $context): mixed
    {
        return match (is_int(value: $value)) {
            false => throw new ValidationFailedException(message: "{$this->describeInput($value)} is not an integer")
                ->withContext($context),
            default => $value
        };
    }
}