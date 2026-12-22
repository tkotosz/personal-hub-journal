<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * An event of the hub as the journal keeps it: what happened, never what it was about in full (an
 * event's `data` can hold a notification's text or a whole document, so it is not kept).
 */
final readonly class Event
{
    /**
     * @param non-empty-string $id the sender's id of the event, unique for its source
     * @param non-empty-string $source the service that sent it
     * @param string|null $subject the id of the thing it is about
     * @param DateTimeImmutable $time when it happened, as the sender says
     * @param string|null $correlationId the request it came from, as in the services' log lines
     * @param string|null $traceId the trace it belongs to: the events of one chain share it
     * @param string|null $actor who did it, as the sender says: `owner`, an agent, a service, or `system`
     * @param DateTimeImmutable $recordedAt when the journal took it
     */
    public function __construct(
        public string $id,
        public string $source,
        public EventType $type,
        public ?string $subject,
        public DateTimeImmutable $time,
        public Outcome $outcome,
        public ?string $correlationId,
        public ?string $traceId,
        public ?string $actor,
        public DateTimeImmutable $recordedAt,
    ) {
    }
}
