<?php

declare(strict_types=1);

namespace App\Application\ShowServices\ReadModel;

use DateTimeImmutable;

/** How every service is, and when the alerts last answered (null: never). */
final readonly class ServiceStates
{
    /** @param list<ServiceState> $services by name */
    public function __construct(public ?DateTimeImmutable $checkedAt, public array $services)
    {
    }
}
