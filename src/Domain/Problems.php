<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The problems kept, and when the alerts were last read. The store can be down: every method throws then. */
interface Problems
{
    /**
     * @return list<KeptProblem> those going on, the longest first
     * @throws RuntimeException the store is down
     */
    public function goingOn(): array;

    /**
     * Keeps what a reading changed, all of it or nothing.
     *
     * @throws RuntimeException the store is down
     */
    public function save(Changes $changes): void;

    /**
     * Removes the problems that ended before a time.
     *
     * @throws RuntimeException the store is down
     */
    public function removeEndedBefore(DateTimeImmutable $time): void;
}
