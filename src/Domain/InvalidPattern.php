<?php

declare(strict_types=1);

namespace App\Domain;

use Turnout\Pipeline\DomainError;

/** A pattern of event types that is none (`BindingPattern`). */
final readonly class InvalidPattern implements DomainError
{
    public function __construct(public string $pattern)
    {
    }
}
