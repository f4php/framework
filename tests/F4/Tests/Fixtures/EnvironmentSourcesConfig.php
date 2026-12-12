<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\FromEnvironmentVariable;
use F4\Config\SensitiveParameter;

/** Constants read from environment variables, with named and positional arguments. */
class EnvironmentSourcesConfig extends AbstractConfig
{
    #[FromEnvironmentVariable(name: 'F4_TEST_DB_NAME')]
    public const string DB_NAME = '';

    #[FromEnvironmentVariable('F4_TEST_PAGE_SIZE')]
    public const int PAGE_SIZE = 20;

    #[FromEnvironmentVariable(name: 'F4_TEST_DB_PORT')]
    public const string DB_PORT = '5432';

    #[FromEnvironmentVariable(name: 'F4_TEST_RATIO')]
    public const float RATIO = 0.5;

    #[FromEnvironmentVariable(name: 'F4_TEST_TIMEOUT')]
    public const ?int TIMEOUT = 30;

    #[FromEnvironmentVariable(name: 'F4_TEST_FEATURES')]
    public const ?array FEATURES = [];

    #[SensitiveParameter]
    #[FromEnvironmentVariable(name: 'F4_TEST_DB_PASSWORD')]
    public const string DB_PASSWORD = '';

    #[SensitiveParameter]
    public const string API_KEY = 'literal-secret';
}
