<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CountEvents\CountEvents;
use App\Application\CountEvents\ReadModel\CountQuery;
use App\Application\CountEvents\ReadModel\EventCount;
use App\Application\ListEvents\ReadModel\EventFilter;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CountEvents use case (features/count_events.feature). */
final class CountEventsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the events of :service are counted')]
    public function countedOf(string $service): void
    {
        $this->count(new EventFilter([$service], null, [], null, null, null, null));
    }

    #[When('all events are counted')]
    public function countedAll(): void
    {
        $this->count(EventFilter::everything());
    }

    #[Then('the count is :count')]
    public function countIs(int $count): void
    {
        Assert::eq($this->lastResult->value, new EventCount($count));
    }

    private function count(EventFilter $filter): void
    {
        $this->lastResult->value = $this->pipelines->run(CountEvents::class, new CountQuery($filter));
    }
}
