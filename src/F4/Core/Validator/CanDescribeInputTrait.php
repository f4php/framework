<?php

declare(strict_types=1);

namespace F4\Core\Validator;

use function is_array;
use function is_bool;
use function is_scalar;

/**
 * For validation messages. Request input can be missing (null), an array (?q[]=x)
 * or a JSON scalar; interpolating an array into a string raises a warning, which
 * F4's error handler turns into an error response instead of a validation failure.
 */
trait CanDescribeInputTrait
{
    /**
     * Returns a quoted scalar, or a word for null, arrays and objects.
     */
    protected function describeInput(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool(value: $value) => $value ? 'true' : 'false',
            is_scalar(value: $value) => "'{$value}'",
            is_array(value: $value) => 'an array',
            default => 'an object',
        };
    }
}
