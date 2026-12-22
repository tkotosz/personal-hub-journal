<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\RecordEvent\Data\ArrivedEvent;
use App\Application\RecordEvent\RecordEvent;
use App\Domain\InvalidEvent;
use CloudEvents\V1\CloudEventInterface;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue recorded. Its content (`data`)
 * stops here, but for a finished run's status. A repeat needs no check of its own: the journal
 * keeps an event once. An event that breaks the contract is logged and dropped (trying again would
 * not fix it); a use case's `BrokenPipe` throws, so the message goes back on the queue and is
 * tried again in a later round.
 *
 * No line and no span of its own per event: every event of the hub passes here, and the journal
 * would write about each a second time.
 */
final readonly class HandleEvent
{
    public function __construct(private Pipelines $pipelines, private LoggerInterface $logger)
    {
    }

    /** @throws RuntimeException when the store is down: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $data = $event->getData();
        $time = $event->getTime();
        $result = $this->pipelines->run(RecordEvent::class, new ArrivedEvent(
            $event->getId(),
            $event->getSource(),
            $event->getType(),
            $event->getSubject(),
            $time === null ? null : DateTimeImmutable::createFromInterface($time),
            is_array($data) ? self::text($data['status'] ?? null) : null,
            self::text($event->getExtension('correlationid')),
            self::traceId(self::text($event->getExtension('traceparent'))),
            self::text($event->getExtension('actor')),
        ));
        if ($result instanceof InvalidEvent) {
            $this->logger->warning('Event dropped: {reason}', [
                'reason' => $result->reason,
                'eventId' => $event->getId(),
                'source' => $event->getSource(),
            ]);
        }
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Recording {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }

    /** The trace a W3C `traceparent` names (`00-<trace id>-<span id>-<flags>`). */
    private static function traceId(?string $traceparent): ?string
    {
        $id = explode('-', $traceparent ?? '')[1] ?? '';

        return strlen($id) === 32 && ctype_xdigit($id) ? $id : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
