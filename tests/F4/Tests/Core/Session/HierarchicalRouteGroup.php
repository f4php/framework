<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use F4\Core\RouteGroup;

class HierarchicalRouteGroup extends RouteGroup
{
    protected function useSessionHierarchy(): bool
    {
        return true;
    }
}
