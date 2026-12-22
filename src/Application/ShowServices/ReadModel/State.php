<?php

declare(strict_types=1);

namespace App\Application\ShowServices\ReadModel;

/** How a service is. */
enum State
{
    case Ok;
    case Attention;
    case Failing;
    case Unknown;
}
