<?php

declare(strict_types=1);

namespace App\Application\ShowActivity\ReadModel;

use App\Domain\EventType;
use DateTimeImmutable;

/** The events of one type from one source, added up. */
final readonly class TypeActivity
{
    public function __construct(
        public string $source,
        public EventType $type,
        public int $count,
        public int $failed,
        public DateTimeImmutable $lastAt,
    ) {
    }
}
