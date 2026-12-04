<?php

declare(strict_types=1);

namespace F4\Tests\Core;

use F4\Core;
use F4\Core\CoreApiInterface;

class MockCore extends Core implements CoreApiInterface {
    public function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        return parent::handleError($errno, $errstr, $errfile, $errline);
    }
}
