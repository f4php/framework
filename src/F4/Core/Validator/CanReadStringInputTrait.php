<?php

declare(strict_types=1);

namespace F4\Core\Validator;

use function is_scalar;

/**
 * For filters that work on text. Request input can be missing (null), an array (?q[]=x)
 * or a JSON scalar, and a sanitizing filter must not fail on any of them.
 */
trait CanReadStringInputTrait
{
    /**
     * Returns scalars as strings, and null for null, arrays and objects,
     * so that the parameter's default value applies.
     */
    protected function readString(mixed $value): ?string
    {
        return is_scalar(value: $value) ? (string) $value : null;
    }
}
