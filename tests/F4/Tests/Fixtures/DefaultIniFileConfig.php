<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

use F4\AbstractConfig;
use F4\Config\FromIniFile;

/** A constant read from the default settings.ini. */
class DefaultIniFileConfig extends AbstractConfig
{
    #[FromIniFile(name: 'REGION')]
    public const ?string REGION = 'unused';
}
