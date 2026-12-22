<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

use RuntimeException;

/** The journal as the lists read it. It can be down: every method throws then. */
interface JournalView
{
    /**
     * @param int|null $after only events after this position, in the order asked for
     * @param int<1, max> $most
     * @return list<KeptEvent>
     * @throws RuntimeException the store is down
     */
    public function find(EventFilter $filter, Order $order, ?int $after, int $most): array;

    /** @throws RuntimeException the store is down */
    public function count(EventFilter $filter): int;
}
