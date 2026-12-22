<?php

declare(strict_types=1);

namespace App\Application\ListPastProblems\ReadModel;

use App\Domain\KeptProblem;

/** Problems that are over. */
final readonly class PastProblems
{
    /** @param list<KeptProblem> $problems the last to end first */
    public function __construct(public array $problems)
    {
    }
}
