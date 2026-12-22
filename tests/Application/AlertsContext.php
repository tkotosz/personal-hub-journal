<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Changes;
use App\Domain\Level;
use App\Domain\Problem;
use App\Domain\Problems;
use App\Infrastructure\InMemory\InMemoryAlerts;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: what the platform's alerts say, and the time passing. */
final class AlertsContext implements Context
{
    private const string BLIND = 'No measurements';
    private const string COLLECTOR = 'telemetry-collector';

    public function __construct(
        private readonly InMemoryAlerts $alerts,
        private readonly Problems $problems,
        private readonly FixedClock $clock,
    ) {
    }

    #[Given('the alert :title fires for :service since :minutes minutes')]
    public function fires(string $title, string $service, int $minutes): void
    {
        $this->alerts->fire($this->problem($title, $service, Level::Failing, $minutes));
    }

    #[Given('the alert :title asks for attention to :service since :minutes minutes')]
    public function asksForAttention(string $title, string $service, int $minutes): void
    {
        $this->alerts->fire($this->problem($title, $service, Level::Attention, $minutes));
    }

    #[Given('the alert :title fires for :service :count times')]
    public function firesOften(string $title, string $service, int $count): void
    {
        $this->alerts->fire($this->problem($title, $service, Level::Failing, 0, $count));
    }

    #[Given('the alert :title no longer fires for :service')]
    public function noLongerFires(string $title, string $service): void
    {
        $this->alerts->clear($service, $title);
    }

    #[Given('nothing is measured since :minutes minutes')]
    public function nothingIsMeasured(int $minutes): void
    {
        $this->alerts->fire($this->problem(self::BLIND, self::COLLECTOR, Level::Failing, $minutes, blinds: true));
    }

    #[When('everything is measured again')]
    public function isMeasuredAgain(): void
    {
        $this->alerts->clear(self::COLLECTOR, self::BLIND);
    }

    #[Given('the alerts do not answer: :reason')]
    public function doNotAnswer(string $reason): void
    {
        $this->alerts->fallSilent($reason);
    }

    #[Given('/^the problem "([^"]+)" of (\S+) was over (\d+) (hours|days) ago$/')]
    public function wasOver(string $title, string $service, int $count, string $unit): void
    {
        $at = $this->clock->now()->modify("-$count $unit");
        $this->problems->save(new Changes($at, [new Problem($service, $title, Level::Failing, '', 1, $at)], [], []));
        $goingOn = $this->problems->goingOn();
        Assert::count($goingOn, 1);
        $this->problems->save(new Changes($at, [], [], [$goingOn[0]->id]));
    }

    #[When('/^(\d+) minutes? pass(?:es)?$/')]
    public function pass(int $minutes): void
    {
        $this->clock->now = $this->clock->now->modify("+$minutes minutes");
    }

    private function problem(
        string $title,
        string $service,
        Level $level,
        int $minutes,
        int $alerts = 1,
        bool $blinds = false,
    ): Problem {
        $since = $this->clock->now()->modify("-$minutes minutes");

        return new Problem($service, $title, $level, "What $title means", $alerts, $since, $blinds);
    }
}
