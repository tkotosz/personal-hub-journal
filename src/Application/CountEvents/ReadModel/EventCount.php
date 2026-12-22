<?php

declare(strict_types=1);

namespace App\Application\CountEvents\ReadModel;

final readonly class EventCount
{
    public function __construct(public int $count)
    {
    }
}
