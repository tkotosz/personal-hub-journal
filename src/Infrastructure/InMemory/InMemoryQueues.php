<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ShowQueues\ReadModel\Queue;
use App\Application\ShowQueues\ReadModel\QueuesView;
use App\Domain\NoAnswer;

/** The broker's queues in memory, set by hand: for the application tests. */
final class InMemoryQueues implements QueuesView
{
    /** @var list<Queue> */
    private array $queues = [];

    private ?NoAnswer $silence = null;

    public function put(Queue $queue): void
    {
        $this->queues[] = $queue;
    }

    public function fallSilent(string $reason): void
    {
        $this->silence = new NoAnswer($reason);
    }

    public function read(): array|NoAnswer
    {
        return $this->silence ?? $this->queues;
    }
}
