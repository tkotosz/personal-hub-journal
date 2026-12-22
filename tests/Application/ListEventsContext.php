<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListEvents\ListEvents;
use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\EventPage;
use App\Application\ListEvents\ReadModel\EventsQuery;
use App\Application\ListEvents\ReadModel\ListedEvent;
use App\Application\ListEvents\ReadModel\Order;
use App\Domain\BindingPattern;
use App\Domain\Outcome;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListEvents use case (features/list_events.feature). */
final class ListEventsContext implements Context
{
    /** the last event the owner saw */
    private ?int $seen = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    /** @param int<1, 200> $count */
    #[When('the owner lists :count events')]
    public function lists(int $count): void
    {
        $this->run(new EventsQuery(EventFilter::everything(), Order::NewestFirst, $count, null));
    }

    #[When('the owner goes on from there')]
    public function goesOn(): void
    {
        $events = $this->page()->events;
        Assert::notEmpty($events);
        $last = $events[count($events) - 1]->position;
        $this->run(new EventsQuery(EventFilter::everything(), Order::NewestFirst, 50, $last));
    }

    #[Given('the owner has seen everything')]
    public function hasSeenEverything(): void
    {
        $this->lists(1);
        $this->seen = $this->page()->events[0]->position;
    }

    #[When('the owner asks what came since')]
    public function asksWhatCameSince(): void
    {
        $this->run(new EventsQuery(EventFilter::everything(), Order::OldestFirst, 50, $this->seen));
    }

    #[When('the owner lists the events of :service')]
    public function listsOfAService(string $service): void
    {
        $this->filtered(new EventFilter([$service], null, [], null, null, null, null));
    }

    #[When('the owner lists the events of type :pattern')]
    public function listsOfAType(string $pattern): void
    {
        $this->filtered(new EventFilter(null, [self::pattern($pattern)], [], null, null, null, null));
    }

    #[When('the owner lists the events without type :pattern')]
    public function listsWithoutAType(string $pattern): void
    {
        $this->filtered(new EventFilter(null, null, [self::pattern($pattern)], null, null, null, null));
    }

    #[When('the owner lists the failures')]
    public function listsFailures(): void
    {
        $this->filtered(new EventFilter(null, null, [], null, null, Outcome::Failed, null));
    }

    #[When('the owner lists what :actor did')]
    public function listsWhatSomeoneDid(string $actor): void
    {
        $this->filtered(new EventFilter(null, null, [], null, null, null, [$actor]));
    }

    #[When('the owner lists the chain :chain')]
    public function listsAChain(string $chain): void
    {
        $this->filtered(new EventFilter(null, null, [], null, $chain, null, null));
    }

    #[Then('the events are :types')]
    public function eventsAre(string $types): void
    {
        $listed = array_map(
            static fn (ListedEvent $event): string => $event->event->type->asString(),
            $this->page()->events,
        );
        Assert::same(implode(', ', $listed), $types);
    }

    #[Then('there are more')]
    public function thereAreMore(): void
    {
        Assert::true($this->page()->hasNextPage);
    }

    #[Then('there are no more')]
    public function thereAreNoMore(): void
    {
        Assert::false($this->page()->hasNextPage);
    }

    #[Then(':type went to :services')]
    public function wentTo(string $type, string $services): void
    {
        foreach ($this->page()->events as $event) {
            if ($event->event->type->asString() === $type) {
                Assert::same(implode(', ', $event->receivedBy), $services);

                return;
            }
        }
        throw new LogicException("No $type is listed");
    }

    #[Then('it was done by :actor')]
    public function doneBy(string $actor): void
    {
        Assert::same($this->page()->events[0]->event->actor, $actor);
    }

    #[Then('nobody is named')]
    public function nobodyIsNamed(): void
    {
        Assert::null($this->page()->events[0]->event->actor);
    }

    private function filtered(EventFilter $filter): void
    {
        $this->run(new EventsQuery($filter, Order::NewestFirst, 50, null));
    }

    private function run(EventsQuery $query): void
    {
        $this->lastResult->value = $this->pipelines->run(ListEvents::class, $query);
    }

    private function page(): EventPage
    {
        Assert::isInstanceOf($this->lastResult->value, EventPage::class);

        return $this->lastResult->value;
    }

    private static function pattern(string $pattern): BindingPattern
    {
        $read = BindingPattern::from($pattern);
        Assert::isInstanceOf($read, BindingPattern::class);

        return $read;
    }
}
