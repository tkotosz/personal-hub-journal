<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowActivity\ReadModel\Activity;
use App\Application\ShowActivity\ReadModel\ActivityQuery;
use App\Application\ShowActivity\ShowActivity;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowActivity use case (features/show_activity.feature). */
final class ShowActivityContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    /** @param int<1, 1440> $minutes */
    #[When('the owner asks for the last :minutes minutes')]
    public function asks(int $minutes): void
    {
        $this->lastResult->value = $this->pipelines->run(ShowActivity::class, new ActivityQuery($minutes));
    }

    #[Then(':service sent :sent, received :received and failed :failed')]
    public function did(string $service, int $sent, int $received, int $failed): void
    {
        Assert::isInstanceOf($this->lastResult->value, Activity::class);
        foreach ($this->lastResult->value->services as $activity) {
            if ($activity->service === $service) {
                Assert::same([$activity->sent, $activity->received, $activity->failed], [$sent, $received, $failed]);

                return;
            }
        }
        throw new LogicException("$service is not there");
    }
}
