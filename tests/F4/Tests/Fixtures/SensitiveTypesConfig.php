<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\SensitiveParameter;

/** Sensitive literals of each type, stripped to the type's empty value by LoaderTest. */
class SensitiveTypesConfig extends AbstractConfig
{
    #[SensitiveParameter]
    public const string API_KEY = 'secret';

    #[SensitiveParameter]
    public const int CLIENT_ID = 12345;

    #[SensitiveParameter]
    public const float SIGNING_RATIO = 0.75;

    #[SensitiveParameter]
    public const bool BACKDOOR_ENABLED = true;

    #[SensitiveParameter]
    public const array CREDENTIALS = ['user' => 'admin'];

    #[SensitiveParameter]
    public const ?int PIN = 1234;
}
