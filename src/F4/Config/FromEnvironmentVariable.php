<?php

declare(strict_types=1);

namespace F4\Config;

use Attribute;
use F4\Config\ConfigAttribute;
use ReflectionNamedType;

use function getenv;
use function json_decode;
use function json_validate;

/**
 * Reads a constant's value from an environment variable when create-config generates a configuration.
 *
 * Only the process environment is read (as set by the shell, the container or putenv()), never $_ENV, $_SERVER or a .env file:
 * use FromIniFile to read values from a file.
 *
 * The variable's text is cast to the constant's type, so values like 05432 or 1.10 stay as written in a string constant.
 * An array constant expects the variable to hold JSON.
 */
#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
class FromEnvironmentVariable extends ConfigAttribute
{
    protected string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    /**
     * Returns the variable's value cast to $castAsType, or null when the variable is not set.
     */
    public function getValue(?ReflectionNamedType $castAsType = null): mixed
    {
        $text = getenv(name: $this->name, local_only: true);
        $this->value = match (true) {
            $text === false => null,
            $castAsType?->getName() === 'array' && json_validate(json: $text) => json_decode(json: $text, associative: true),
            default => $text,
        };
        return parent::getValue(castAsType: $castAsType);
    }

}
