<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/**
 * What was asked (the platform's alerts, the message broker) did not answer, or said nothing that can
 * be trusted: nobody knows.
 */
final readonly class NoAnswer implements DomainError
{
    public function __construct(public string $reason)
    {
    }
}
