<?php

declare(strict_types=1);

namespace App\Application\CheckServices\Component;

use App\Application\CheckServices\Data\Checked;
use App\Domain\Changes;
use App\Domain\KeptProblem;
use App\Domain\Problem;
use App\Domain\Problems;
use App\Domain\Reading;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * What the alerts say compared with what is kept: a problem not known yet began, one still told goes
 * on, one no longer told is over. While a problem blinds the monitoring, the alerts fall silent
 * without anything being solved, so none is over then. The store can be down: that throws.
 */
final readonly class KeepProblems
{
    public function __construct(private Problems $problems, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(Reading $reading): Checked
    {
        $blind = array_any($reading->problems, static fn (Problem $problem): bool => $problem->blinds);
        $begun = $reading->problems;
        $goingOn = [];
        $over = [];
        foreach ($this->problems->goingOn() as $kept) {
            $told = array_find($reading->problems, $kept->problem->isTheSameAs(...));
            if ($told !== null) {
                $goingOn[] = new KeptProblem($kept->id, $kept->problem->goesOnAs($told), null);
                $begun = array_filter($begun, static fn (Problem $problem): bool => $problem !== $told);
            } elseif ($blind) {
                $goingOn[] = $kept;
            } else {
                $over[] = $kept->id;
            }
        }
        $begun = array_values($begun);
        $this->problems->save(new Changes($this->clock->now(), $begun, $goingOn, $over));

        return new Checked(count($begun) + count($goingOn));
    }
}
