<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

/** A page of the journal. */
final readonly class EventPage
{
    /** @param list<ListedEvent> $events */
    public function __construct(public array $events, public bool $hasNextPage)
    {
    }
}
