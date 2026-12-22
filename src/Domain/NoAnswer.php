<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** The alerts could not be read, or say nothing that can be trusted: nobody knows how the services are. */
final readonly class NoAnswer implements DomainError
{
    public function __construct(public string $reason)
    {
    }
}
