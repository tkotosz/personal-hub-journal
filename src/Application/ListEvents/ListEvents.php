<?php

declare(strict_types=1);

namespace App\Application\ListEvents;

use App\Application\ListEvents\Component\FindEvents;
use App\Application\ListEvents\ReadModel\EventPage;
use App\Application\ListEvents\ReadModel\EventsQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the journal's events, a page at a time, in the order they arrived. */
final readonly class ListEvents
{
    /** @return Pipeline<EventsQuery, EventPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EventsQuery::class, 'List events')
            ->pipe(FindEvents::class);
    }
}
