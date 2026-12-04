<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\FromIniFile;

/** A constant read from a file that does not exist. */
class MissingIniFileConfig extends AbstractConfig
{
    #[FromIniFile(name: 'DB_HOST', file: 'absent.ini')]
    public const string DB_HOST = '';
}
