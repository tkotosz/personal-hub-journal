<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** What a reading of the alerts changed. */
final readonly class Changes
{
    /**
     * @param DateTimeImmutable $at when the alerts were read
     * @param list<Problem> $begun
     * @param list<KeptProblem> $goingOn as they are told now
     * @param list<int> $over the ids of those that ended
     */
    public function __construct(
        public DateTimeImmutable $at,
        public array $begun,
        public array $goingOn,
        public array $over,
    ) {
    }
}
