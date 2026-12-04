<?php

declare(strict_types=1);

namespace F4\Core\Validator;

use Attribute;
use F4\Core\Validator\ValidationContextInterface;
use F4\Core\Validator\ValidatorAttributeInterface;

use function preg_match;

#[Attribute(Attribute::TARGET_PARAMETER)]
class RegExp implements ValidatorAttributeInterface
{
    use CanReadStringInputTrait;

    public function __construct(protected readonly string $pattern, protected readonly int|string $group, protected readonly int $flags = 0) {}
    public function getFilteredValue(mixed $value, ValidationContextInterface $context): mixed
    {
        $string = $this->readString(value: $value);
        if ($string === null) {
            return null;
        }
        return match (preg_match(pattern: $this->pattern, subject: $string, matches: $matches, flags: $this->flags)) {
            false, 0 => null,
            default => $matches[$this->group]
        };
    }
}