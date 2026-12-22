<?php

declare(strict_types=1);

namespace App\Application\CountEvents\ReadModel;

use App\Application\ListEvents\ReadModel\EventFilter;

/** The command: how many events the filter lets through. */
final readonly class CountQuery
{
    public function __construct(public EventFilter $filter)
    {
    }
}
