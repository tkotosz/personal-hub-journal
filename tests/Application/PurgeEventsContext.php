<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\PurgeEvents\Data\Purged;
use App\Application\PurgeEvents\Data\PurgeRequest;
use App\Application\PurgeEvents\PurgeEvents;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the PurgeEvents use case (features/purge_events.feature). */
final class PurgeEventsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the old events are removed')]
    public function remove(): void
    {
        $this->lastResult->value = $this->pipelines->run(PurgeEvents::class, new PurgeRequest());
    }

    #[Then(':count event(s) is/are removed')]
    public function removed(int $count): void
    {
        Assert::eq($this->lastResult->value, new Purged($count));
    }
}
