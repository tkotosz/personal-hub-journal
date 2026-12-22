<?php

declare(strict_types=1);

namespace App\Application\RecordEvent\Data;

/** The event is in the journal: new, or already there (the broker delivers at least once). */
final readonly class Recorded
{
    public function __construct(public bool $new)
    {
    }
}
