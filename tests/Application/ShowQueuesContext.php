<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowQueues\ReadModel\Queue;
use App\Application\ShowQueues\ReadModel\QueuesQuery;
use App\Application\ShowQueues\ReadModel\QueueState;
use App\Application\ShowQueues\ReadModel\QueueStates;
use App\Application\ShowQueues\ShowQueues;
use App\Domain\NoAnswer;
use App\Infrastructure\InMemory\InMemoryQueues;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowQueues use case (features/show_queues.feature). */
final class ShowQueuesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly InMemoryQueues $queues,
    ) {
    }

    #[Given(':waiting messages wait in the queue :name, with :inProgress in progress and :handled handled')]
    public function wait(int $waiting, string $name, int $inProgress, int $handled): void
    {
        $this->queues->put(new Queue($name, $waiting, $inProgress, $handled));
    }

    #[Given('the message broker does not answer')]
    public function doesNotAnswer(): void
    {
        $this->queues->fallSilent('The message broker did not answer');
    }

    #[When('the owner asks how busy the queues are')]
    public function asks(): void
    {
        $this->lastResult->value = $this->pipelines->run(ShowQueues::class, new QueuesQuery());
    }

    /** @param string $names comma-separated */
    #[Then('the queues are :names')]
    public function are(string $names): void
    {
        Assert::same(
            array_map(static fn (QueueState $state): string => $state->queue->name, $this->states()),
            explode(', ', $names),
        );
    }

    #[Then('the queue :name has :waiting waiting, :inProgress in progress and :handled handled')]
    public function has(string $name, int $waiting, int $inProgress, int $handled): void
    {
        Assert::eq($this->state($name)->queue, new Queue($name, $waiting, $inProgress, $handled));
    }

    #[Then('somebody reads the queue :name')]
    public function isRead(string $name): void
    {
        Assert::true($this->state($name)->isRead);
    }

    #[Then('nobody reads the queue :name')]
    public function isNotRead(string $name): void
    {
        Assert::false($this->state($name)->isRead);
    }

    #[Then('nobody knows how busy the queues are')]
    public function nobodyKnows(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NoAnswer::class);
    }

    private function state(string $name): QueueState
    {
        $state = array_find($this->states(), static fn (QueueState $state): bool => $state->queue->name === $name);
        Assert::notNull($state);

        return $state;
    }

    /** @return list<QueueState> */
    private function states(): array
    {
        Assert::isInstanceOf($this->lastResult->value, QueueStates::class);

        return $this->lastResult->value->queues;
    }
}
