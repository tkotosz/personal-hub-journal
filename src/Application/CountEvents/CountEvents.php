<?php

declare(strict_types=1);

namespace App\Application\CountEvents;

use App\Application\CountEvents\Component\Count;
use App\Application\CountEvents\ReadModel\CountQuery;
use App\Application\CountEvents\ReadModel\EventCount;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case that only reads: how many events a filter lets through. Apart from the list, as
 * counting reads them all and who follows the journal live asks only for what is new.
 */
final readonly class CountEvents
{
    /** @return Pipeline<CountQuery, EventCount, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CountQuery::class, 'Count events')
            ->pipe(Count::class);
    }
}
