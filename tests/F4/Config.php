<?php

declare(strict_types=1);

namespace F4;

use F4\AbstractConfig;
use F4\Tests\Fixtures\SessionHierarchy;

class Config extends AbstractConfig {
    // public const bool DEBUG_MODE = true;
    public const bool SESSION_HANDLERS_HIERARCHY = SessionHierarchy::ENABLED;
    public const array TEMPLATE_PATHS = [
        __DIR__ . ''
    ];
}
