<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\FromIniFile;

/** Constants read from config/.env and config/settings.ini by LoaderTest. */
class IniSourcesConfig extends AbstractConfig
{
    #[FromIniFile(name: 'DB_HOST', file: '.env')]
    public const string DB_HOST = 'localhost';

    #[FromIniFile(name: 'ADMIN_EMAILS')]
    public const array ADMIN_EMAILS = [];

    #[FromIniFile(name: 'RATE_LIMITS')]
    public const array RATE_LIMITS = [];

    #[FromIniFile(name: 'MAINTENANCE')]
    public const bool MAINTENANCE = true;

    #[FromIniFile(name: 'RELEASE')]
    public const string RELEASE = '';

    #[FromIniFile(name: 'DB_PORT')]
    public const string DB_PORT = '';

    #[FromIniFile(name: 'VERSION')]
    public const string VERSION = '';

    #[FromIniFile(name: 'ABSENT_KEY')]
    public const ?string ABSENT_KEY = 'unused';
}
