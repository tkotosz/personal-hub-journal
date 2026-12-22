<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** An event the journal can't keep, and why: its id, source or type is not what the events contract says. */
final readonly class InvalidEvent implements DomainError
{
    public function __construct(public string $reason)
    {
    }
}
