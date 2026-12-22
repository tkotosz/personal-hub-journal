<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

/** The order of arrival, either way: oldest first goes on from an event to what came since. */
enum Order
{
    case NewestFirst;
    case OldestFirst;
}
