<?php

declare(strict_types=1);

namespace App\Application\RecordEvent\Data;

use DateTimeImmutable;

/** The command: an event taken from the broker, its content already left out. */
final readonly class ArrivedEvent
{
    /** @param string|null $status the status its data carries, when it tells of something finished */
    public function __construct(
        public string $id,
        public string $source,
        public string $type,
        public ?string $subject,
        public ?DateTimeImmutable $time,
        public ?string $status,
        public ?string $correlationId,
        public ?string $traceId,
        public ?string $actor,
    ) {
    }
}
