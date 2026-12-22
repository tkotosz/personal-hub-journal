<?php

declare(strict_types=1);

namespace App\Domain;

/** What the alerts say now: every problem there is. */
final readonly class Reading
{
    /** @param list<Problem> $problems one for each service and title */
    public function __construct(public array $problems)
    {
    }
}
