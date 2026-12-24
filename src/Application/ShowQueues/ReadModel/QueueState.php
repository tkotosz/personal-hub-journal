<?php

declare(strict_types=1);

namespace App\Application\ShowQueues\ReadModel;

/** A queue, and whether a running service reads it: what waits in one nobody reads waits forever. */
final readonly class QueueState
{
    public function __construct(public Queue $queue, public bool $isRead)
    {
    }
}
