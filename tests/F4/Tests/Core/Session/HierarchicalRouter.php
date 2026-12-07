<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use F4\Core\Router;

class HierarchicalRouter extends Router
{
    protected function useSessionHierarchy(): bool
    {
        return true;
    }
}
