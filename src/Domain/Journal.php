<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The events kept, in the order they arrived. The store can be down: every method throws then. */
interface Journal
{
    /**
     * Keeps an event; one already kept (the same source and id) changes nothing.
     *
     * @return bool whether it is new
     * @throws RuntimeException the store is down
     */
    public function add(Event $event): bool;

    /**
     * Removes the events recorded before a time.
     *
     * @return int how many
     * @throws RuntimeException the store is down
     */
    public function removeRecordedBefore(DateTimeImmutable $time): int;
}
