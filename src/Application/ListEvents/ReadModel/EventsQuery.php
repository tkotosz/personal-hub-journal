<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

/** The command: a page of the events a filter lets through. */
final readonly class EventsQuery
{
    /**
     * @param int<1, 200> $first
     * @param int|null $after the position to go on from: the events after it in the chosen order
     */
    public function __construct(
        public EventFilter $filter,
        public Order $order,
        public int $first,
        public ?int $after,
    ) {
    }
}
