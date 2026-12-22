<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowServices\ReadModel\ServiceState;
use App\Application\ShowServices\ReadModel\ServiceStates;
use App\Application\ShowServices\ReadModel\State;
use App\Application\ShowServices\ReadModel\StatesQuery;
use App\Application\ShowServices\ShowServices;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowServices use case (features/show_services.feature). */
final class ShowServicesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly FixedClock $clock,
    ) {
    }

    #[When('the owner asks how the services are')]
    public function asks(): void
    {
        $this->lastResult->value = $this->pipelines->run(ShowServices::class, new StatesQuery());
    }

    #[Then(':service is all right')]
    public function isAllRight(string $service): void
    {
        Assert::eq($this->of($service), new ServiceState($service, State::Ok, null, []));
    }

    #[Then(':service needs attention since :minutes minutes')]
    public function needsAttention(string $service, int $minutes): void
    {
        $this->is($service, State::Attention, $minutes);
    }

    #[Then(':service is failing since :minutes minutes')]
    public function isFailing(string $service, int $minutes): void
    {
        $this->is($service, State::Failing, $minutes);
    }

    #[Then(':service is unknown since :minutes minutes')]
    public function isUnknownSince(string $service, int $minutes): void
    {
        $this->is($service, State::Unknown, $minutes);
    }

    #[Then(':service is unknown')]
    public function isUnknown(string $service): void
    {
        Assert::same($this->of($service)?->state, State::Unknown);
    }

    #[Then(':service has :count problems')]
    public function has(string $service, int $count): void
    {
        Assert::count($this->of($service)->problems ?? [], $count);
    }

    #[Then(':service is not there')]
    public function isNotThere(string $service): void
    {
        Assert::null($this->of($service));
    }

    private function is(string $service, State $state, int $minutes): void
    {
        $found = $this->of($service);
        Assert::same($found?->state, $state);
        Assert::eq($found->since, $this->clock->now()->modify("-$minutes minutes"));
    }

    private function of(string $service): ?ServiceState
    {
        Assert::isInstanceOf($this->lastResult->value, ServiceStates::class);

        return array_find(
            $this->lastResult->value->services,
            static fn (ServiceState $state): bool => $state->service === $service,
        );
    }
}
