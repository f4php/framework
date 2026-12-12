<?php

declare(strict_types=1);

namespace F4\Config;

use Attribute;
use ErrorException;
use ReflectionNamedType;

use function filter_var;
use function get_debug_type;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
class ConfigAttribute
{

    public function __construct(protected mixed $value = null)
    {
    }

    /**
     * Returns the attribute's value, cast to $castAsType when one is given.
     */
    public function getValue(?ReflectionNamedType $castAsType = null): mixed
    {
        return $this->getCastValue(castType: $castAsType);
    }

    /**
     * Casts the attribute's value to $castType. A string is converted to int, float or bool when it holds a valid value of that type,
     * and an int or float to string; an int is also widened to float. Any other conversion is an error.
     */
    protected function getCastValue(?ReflectionNamedType $castType): mixed
    {
        $value = $this->value;
        if ($castType === null || $castType->getName() === 'mixed' || ($value === null && $castType->allowsNull())) {
            return $value;
        }
        $castValue = match ($castType->getName()) {
            'string' => match (true) {
                is_string(value: $value) => $value,
                is_int(value: $value), is_float(value: $value) => (string) $value,
                default => null,
            },
            'int' => match (true) {
                is_int(value: $value) => $value,
                is_string(value: $value) => filter_var(value: $value, filter: FILTER_VALIDATE_INT, options: FILTER_NULL_ON_FAILURE),
                default => null,
            },
            'float' => match (true) {
                is_float(value: $value), is_int(value: $value) => (float) $value,
                is_string(value: $value) => filter_var(value: $value, filter: FILTER_VALIDATE_FLOAT, options: FILTER_NULL_ON_FAILURE),
                default => null,
            },
            'bool' => match (true) {
                is_bool(value: $value) => $value,
                is_string(value: $value) => filter_var(value: $value, filter: FILTER_VALIDATE_BOOLEAN, options: FILTER_NULL_ON_FAILURE),
                default => null,
            },
            'array' => is_array(value: $value) ? $value : null,
            default => null,
        };
        if ($castValue === null) {
            throw new ErrorException(message: 'cannot cast ' . get_debug_type(value: $value) . " to {$castType->getName()}");
        }
        return $castValue;
    }

}
