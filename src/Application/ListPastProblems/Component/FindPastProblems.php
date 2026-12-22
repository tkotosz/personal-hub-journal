<?php

declare(strict_types=1);

namespace App\Application\ListPastProblems\Component;

use App\Application\ListPastProblems\ReadModel\PastProblems;
use App\Application\ListPastProblems\ReadModel\PastQuery;
use App\Application\ShowServices\ReadModel\ProblemsView;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** The problems that ended in the last days, at most 200. The store can be down: that throws. */
final readonly class FindPastProblems
{
    private const int MOST = 200;

    public function __construct(private ProblemsView $problems, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(PastQuery $query): PastProblems
    {
        return new PastProblems(
            $this->problems->endedSince($this->clock->now()->modify("-$query->days days"), self::MOST),
        );
    }
}
