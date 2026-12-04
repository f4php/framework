<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\FromIniFile;

/** A constant read from a folder given with path:, relative to the project root. */
class IniPathConfig extends AbstractConfig
{
    #[FromIniFile(name: 'REGION', file: 'deploy.ini', path: 'deploy/')]
    public const string REGION = '';
}
