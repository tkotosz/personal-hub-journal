<?php

declare(strict_types=1);

namespace App\Application\ShowActivity\ReadModel;

use DateTimeImmutable;
use RuntimeException;

/** The journal as the activity reads it. It can be down: that throws. */
interface ActivityView
{
    /**
     * @return list<TypeActivity> the events recorded at or after the time, by source and type
     * @throws RuntimeException the store is down
     */
    public function since(DateTimeImmutable $time): array;
}
