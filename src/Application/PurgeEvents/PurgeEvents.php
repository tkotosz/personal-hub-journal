<?php

declare(strict_types=1);

namespace App\Application\PurgeEvents;

use App\Application\PurgeEvents\Component\RemoveOldEvents;
use App\Application\PurgeEvents\Data\Purged;
use App\Application\PurgeEvents\Data\PurgeRequest;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case the worker runs once a day: events older than 30 days removed, routine ones after one. */
final readonly class PurgeEvents
{
    /** @return Pipeline<PurgeRequest, Purged, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurgeRequest::class, 'Purge events')
            ->pipe(RemoveOldEvents::class);
    }
}
