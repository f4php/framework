<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\FromEnvironmentVariable;

/** An int constant read from an environment variable, for cast errors. */
class EnvironmentTypeMismatchConfig extends AbstractConfig
{
    #[FromEnvironmentVariable(name: 'F4_TEST_PAGE_SIZE')]
    public const int PAGE_SIZE = 20;

    #[FromEnvironmentVariable(name: 'F4_TEST_FEATURES')]
    public const ?array FEATURES = [];
}
