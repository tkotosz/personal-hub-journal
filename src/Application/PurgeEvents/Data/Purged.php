<?php

declare(strict_types=1);

namespace App\Application\PurgeEvents\Data;

/** How many events were removed. */
final readonly class Purged
{
    public function __construct(public int $count)
    {
    }
}
