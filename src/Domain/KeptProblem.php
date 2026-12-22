<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A problem the journal keeps: going on, or over. */
final readonly class KeptProblem
{
    public function __construct(public int $id, public Problem $problem, public ?DateTimeImmutable $endedAt)
    {
    }
}
