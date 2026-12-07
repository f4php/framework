<?php

declare(strict_types=1);

namespace F4\Tests\Fixtures;

if (!defined('F4_TEST_SESSION_HANDLERS_HIERARCHY')) {
    define('F4_TEST_SESSION_HANDLERS_HIERARCHY', false);
}

final class SessionHierarchy
{
    public const bool ENABLED = \F4_TEST_SESSION_HANDLERS_HIERARCHY;
}
