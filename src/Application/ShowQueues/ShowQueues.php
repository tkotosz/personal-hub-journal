<?php

declare(strict_types=1);

namespace App\Application\ShowQueues;

use App\Application\ShowQueues\Component\ReadQueues;
use App\Application\ShowQueues\ReadModel\QueuesQuery;
use App\Application\ShowQueues\ReadModel\QueueStates;
use App\Domain\NoAnswer;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: how much waits in each queue of the message broker, now. */
final readonly class ShowQueues
{
    /** @return Pipeline<QueuesQuery, QueueStates, NoAnswer|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(QueuesQuery::class, 'Show queues')
            ->pipe(ReadQueues::class);
    }
}
