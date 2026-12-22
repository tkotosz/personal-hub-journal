<?php

declare(strict_types=1);

namespace App\Application\ListPastProblems\ReadModel;

/** The query: the problems of the last days that are over. */
final readonly class PastQuery
{
    /** @param int<1, 30> $days */
    public function __construct(public int $days)
    {
    }
}
