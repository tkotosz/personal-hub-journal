<?php

declare(strict_types=1);

namespace App\Application\ShowQueues\Component;

use App\Application\ShowQueues\ReadModel\Queue;
use App\Application\ShowQueues\ReadModel\QueuesQuery;
use App\Application\ShowQueues\ReadModel\QueueState;
use App\Application\ShowQueues\ReadModel\QueueStates;
use App\Application\ShowQueues\ReadModel\QueuesView;
use App\Domain\Catalog;
use App\Domain\NoAnswer;
use App\Domain\Service;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The broker's queues, each with whether anyone reads it. A queue has the name of the service that
 * reads it (personal-hub's contract/events.md), so one nobody reads is one without a running service
 * of its name that listens to something. The broker can't tell: the services ask it for messages in
 * rounds, so to it none of them is a consumer. The catalog can't be read: that throws.
 */
final readonly class ReadQueues
{
    public function __construct(
        private QueuesView $queues,
        private Catalog $catalog,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the catalog can't be read */
    public function __invoke(QueuesQuery $query): QueueStates|NoAnswer
    {
        $queues = $this->queues->read();
        if ($queues instanceof NoAnswer) {
            return $queues;
        }
        $services = $this->catalog->services();
        usort($queues, static fn (Queue $one, Queue $other): int => $one->name <=> $other->name);

        return new QueueStates($this->clock->now(), array_map(
            static fn (Queue $queue): QueueState => new QueueState($queue, array_any(
                $services,
                static fn (Service $service): bool => $service->name === $queue->name && $service->consumes !== [],
            )),
            $queues,
        ));
    }
}
