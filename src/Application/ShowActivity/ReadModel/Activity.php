<?php

declare(strict_types=1);

namespace App\Application\ShowActivity\ReadModel;

use DateTimeImmutable;

/** What the services did since a time. */
final readonly class Activity
{
    /** @param list<ServiceActivity> $services by name */
    public function __construct(public DateTimeImmutable $since, public array $services)
    {
    }
}
