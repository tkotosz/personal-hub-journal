<?php

declare(strict_types=1);

namespace App\Application\ShowServices\ReadModel;

use App\Domain\KeptProblem;
use DateTimeImmutable;

/** How one service is, since when (null for one that is all right), and why. */
final readonly class ServiceState
{
    /** @param list<KeptProblem> $problems those going on, the longest first */
    public function __construct(
        public string $service,
        public State $state,
        public ?DateTimeImmutable $since,
        public array $problems,
    ) {
    }
}
