<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Alerts;
use App\Domain\NoAnswer;
use App\Domain\Problem;
use App\Domain\Reading;

/** The alerts in memory, set by hand: for the application tests. */
final class InMemoryAlerts implements Alerts
{
    /** @var list<Problem> */
    private array $firing = [];

    private ?NoAnswer $silence = null;

    public function fire(Problem $problem): void
    {
        $this->clear($problem->service, $problem->title);
        $this->firing[] = $problem;
    }

    public function clear(string $service, string $title): void
    {
        $this->firing = array_values(array_filter(
            $this->firing,
            static fn (Problem $problem): bool => $problem->service !== $service || $problem->title !== $title,
        ));
    }

    public function fallSilent(string $reason): void
    {
        $this->silence = new NoAnswer($reason);
    }

    public function answerAgain(): void
    {
        $this->silence = null;
    }

    public function read(): Reading|NoAnswer
    {
        return $this->silence ?? new Reading($this->firing);
    }
}
