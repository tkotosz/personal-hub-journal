<?php

declare(strict_types=1);

namespace App\Application\ListPastProblems;

use App\Application\ListPastProblems\Component\FindPastProblems;
use App\Application\ListPastProblems\ReadModel\PastProblems;
use App\Application\ListPastProblems\ReadModel\PastQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: what was wrong in the last days and is over. */
final readonly class ListPastProblems
{
    /** @return Pipeline<PastQuery, PastProblems, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PastQuery::class, 'List past problems')
            ->pipe(FindPastProblems::class);
    }
}
