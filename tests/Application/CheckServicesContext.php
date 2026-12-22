<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CheckServices\CheckServices;
use App\Application\CheckServices\Data\Checked;
use App\Application\CheckServices\Data\CheckRequest;
use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\KeptProblem;
use App\Domain\NoAnswer;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CheckServices use case (features/check_services.feature). */
final class CheckServicesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $lastResult,
        private readonly ProblemsView $problems,
        private readonly FixedClock $clock,
    ) {
    }

    #[When('the services are checked')]
    public function check(): void
    {
        $this->lastResult->value = $this->pipelines->run(CheckServices::class, new CheckRequest());
    }

    #[Then(':count problem(s) go(es) on')]
    public function goOn(int $count): void
    {
        Assert::eq($this->lastResult->value, new Checked($count));
        Assert::count($this->problems->goingOn(), $count);
    }

    #[Then('the alerts did not answer: :reason')]
    public function didNotAnswer(string $reason): void
    {
        Assert::eq($this->lastResult->value, new NoAnswer($reason));
    }

    #[Then(':service has the problem :title since :minutes minutes')]
    public function has(string $service, string $title, int $minutes): void
    {
        $kept = self::one($this->problems->goingOn(), $service, $title);
        Assert::eq($kept->problem->since, $this->clock->now()->modify("-$minutes minutes"));
    }

    #[Then('the problem :title of :service fired :count times')]
    public function fired(string $title, string $service, int $count): void
    {
        Assert::same(self::one($this->problems->goingOn(), $service, $title)->problem->alerts, $count);
    }

    #[Then('the problem :title of :service ended just now')]
    public function ended(string $title, string $service): void
    {
        $now = $this->clock->now();
        Assert::eq(self::one($this->problems->endedSince($now, 10), $service, $title)->endedAt, $now);
    }

    /** @param list<KeptProblem> $problems */
    private static function one(array $problems, string $service, string $title): KeptProblem
    {
        $found = array_values(array_filter($problems, static fn (KeptProblem $kept): bool
            => $kept->problem->service === $service && $kept->problem->title === $title));
        Assert::count($found, 1);

        return $found[0];
    }
}
