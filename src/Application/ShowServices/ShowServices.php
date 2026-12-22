<?php

declare(strict_types=1);

namespace App\Application\ShowServices;

use App\Application\ShowServices\Component\JudgeServices;
use App\Application\ShowServices\ReadModel\ServiceStates;
use App\Application\ShowServices\ReadModel\StatesQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how every service is. */
final readonly class ShowServices
{
    /** @return Pipeline<StatesQuery, ServiceStates, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatesQuery::class, 'Show services')
            ->pipe(JudgeServices::class);
    }
}
