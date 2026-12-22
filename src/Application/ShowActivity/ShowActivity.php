<?php

declare(strict_types=1);

namespace App\Application\ShowActivity;

use App\Application\ShowActivity\Component\AddUp;
use App\Application\ShowActivity\ReadModel\Activity;
use App\Application\ShowActivity\ReadModel\ActivityQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how busy each service was in the last minutes. */
final readonly class ShowActivity
{
    /** @return Pipeline<ActivityQuery, Activity, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ActivityQuery::class, 'Show activity')
            ->pipe(AddUp::class);
    }
}
