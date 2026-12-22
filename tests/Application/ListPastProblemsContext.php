<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListPastProblems\ListPastProblems;
use App\Application\ListPastProblems\ReadModel\PastProblems;
use App\Application\ListPastProblems\ReadModel\PastQuery;
use App\Domain\KeptProblem;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ListPastProblems use case (features/list_past_problems.feature). */
final class ListPastProblemsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    /** @param int<1, 30> $days */
    #[When('the owner asks for the problems of the last :days day(s)')]
    public function asks(int $days): void
    {
        $this->lastResult->value = $this->pipelines->run(ListPastProblems::class, new PastQuery($days));
    }

    #[Then('the problems are :first of :firstService and :second of :secondService')]
    public function are(string $first, string $firstService, string $second, string $secondService): void
    {
        Assert::same(
            array_map(static fn (KeptProblem $kept): array => [
                $kept->problem->title,
                $kept->problem->service,
            ], $this->problems()),
            [[$first, $firstService], [$second, $secondService]],
        );
    }

    #[Then('there is/are :count problem(s)')]
    public function thereAre(int $count): void
    {
        Assert::count($this->problems(), $count);
    }

    /** @return list<KeptProblem> */
    private function problems(): array
    {
        Assert::isInstanceOf($this->lastResult->value, PastProblems::class);

        return $this->lastResult->value->problems;
    }
}
