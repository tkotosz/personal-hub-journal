<?php

declare(strict_types=1);

namespace App\Application\ShowServices\ReadModel;

use App\Domain\KeptProblem;
use DateTimeImmutable;
use RuntimeException;

/** The problems kept, as they are shown. The store can be down: every method throws then. */
interface ProblemsView
{
    /**
     * @return DateTimeImmutable|null when the alerts last answered; null: never
     * @throws RuntimeException the store is down
     */
    public function checkedAt(): ?DateTimeImmutable;

    /**
     * @return list<KeptProblem> those going on, the longest first
     * @throws RuntimeException the store is down
     */
    public function goingOn(): array;

    /**
     * @return list<KeptProblem> those that ended at or after the time, the last to end first
     * @throws RuntimeException the store is down
     */
    public function endedSince(DateTimeImmutable $time, int $most): array;
}
