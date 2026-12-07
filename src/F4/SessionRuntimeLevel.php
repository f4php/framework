<?php

declare(strict_types=1);

namespace F4;

/**
 * The levels a session handler can be registered at in SessionRuntime.
 * Higher values are more specific; the most specific filled level holds the live session.
 */
enum SessionRuntimeLevel: int
{
    case APP = 0;
    case ROUTE_GROUP = 1;
    case ROUTE = 2;
}
