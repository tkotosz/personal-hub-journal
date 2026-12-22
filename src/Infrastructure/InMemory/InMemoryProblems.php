<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Changes;
use App\Domain\KeptProblem;
use App\Domain\Problems;
use DateTimeImmutable;

/** The problems in memory: for the application tests. */
final class InMemoryProblems implements Problems, ProblemsView
{
    /** @var array<int, KeptProblem> by id */
    private array $kept = [];

    private int $last = 0;

    private ?DateTimeImmutable $checkedAt = null;

    public function goingOn(): array
    {
        $goingOn = array_values(array_filter(
            $this->kept,
            static fn (KeptProblem $kept): bool => $kept->endedAt === null,
        ));
        usort($goingOn, static fn (KeptProblem $a, KeptProblem $b): int
            => [$a->problem->since, $a->id] <=> [$b->problem->since, $b->id]);

        return $goingOn;
    }

    public function save(Changes $changes): void
    {
        foreach ($changes->goingOn as $kept) {
            $this->kept[$kept->id] = $kept;
        }
        foreach ($changes->over as $id) {
            $this->kept[$id] = new KeptProblem($id, $this->kept[$id]->problem, $changes->at);
        }
        foreach ($changes->begun as $problem) {
            $id = ++$this->last;
            $this->kept[$id] = new KeptProblem($id, $problem, null);
        }
        $this->checkedAt = $changes->at;
    }

    public function removeEndedBefore(DateTimeImmutable $time): void
    {
        $this->kept = array_filter(
            $this->kept,
            static fn (KeptProblem $kept): bool => $kept->endedAt === null || $kept->endedAt >= $time,
        );
    }

    public function checkedAt(): ?DateTimeImmutable
    {
        return $this->checkedAt;
    }

    public function endedSince(DateTimeImmutable $time, int $most): array
    {
        $ended = array_values(array_filter(
            $this->kept,
            static fn (KeptProblem $kept): bool => $kept->endedAt !== null && $kept->endedAt >= $time,
        ));
        usort($ended, static fn (KeptProblem $a, KeptProblem $b): int
            => [$b->endedAt, $b->id] <=> [$a->endedAt, $a->id]);

        return array_slice($ended, 0, $most);
    }
}
