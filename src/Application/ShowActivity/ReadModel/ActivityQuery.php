<?php

declare(strict_types=1);

namespace App\Application\ShowActivity\ReadModel;

/** The command: the services' activity in the last minutes. */
final readonly class ActivityQuery
{
    /** @param int<1, 1440> $minutes */
    public function __construct(public int $minutes)
    {
    }
}
