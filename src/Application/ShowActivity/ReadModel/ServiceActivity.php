<?php

declare(strict_types=1);

namespace App\Application\ShowActivity\ReadModel;

use DateTimeImmutable;

/** One service's events. */
final readonly class ServiceActivity
{
    /**
     * @param int $sent the events it sent
     * @param int $received the events of the types it listens to
     * @param int $failed the events it sent that tell of a failure
     * @param DateTimeImmutable|null $lastSentAt when its last one arrived; null when it sent none
     */
    public function __construct(
        public string $service,
        public int $sent,
        public int $received,
        public int $failed,
        public ?DateTimeImmutable $lastSentAt,
    ) {
    }
}
