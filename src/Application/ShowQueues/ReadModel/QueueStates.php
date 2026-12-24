<?php

declare(strict_types=1);

namespace App\Application\ShowQueues\ReadModel;

use DateTimeImmutable;

/** Every queue at a time. */
final readonly class QueueStates
{
    /** @param list<QueueState> $queues by name */
    public function __construct(public DateTimeImmutable $readAt, public array $queues)
    {
    }
}
