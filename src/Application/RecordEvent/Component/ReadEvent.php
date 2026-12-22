<?php

declare(strict_types=1);

namespace App\Application\RecordEvent\Component;

use App\Application\RecordEvent\Data\ArrivedEvent;
use App\Domain\Event;
use App\Domain\EventType;
use App\Domain\InvalidEvent;
use App\Domain\Outcome;
use Psr\Clock\ClockInterface;

/** The arrived event made into the one kept. One without a time of its own happened as it arrived. */
final readonly class ReadEvent
{
    private const int LONGEST = 255;

    public function __construct(private ClockInterface $clock)
    {
    }

    public function __invoke(ArrivedEvent $arrived): Event|InvalidEvent
    {
        if ($arrived->id === '' || strlen($arrived->id) > self::LONGEST) {
            return new InvalidEvent('its id is empty or longer than 255 characters');
        }
        if ($arrived->source === '' || strlen($arrived->source) > self::LONGEST) {
            return new InvalidEvent('its source is empty or longer than 255 characters');
        }
        $type = EventType::from($arrived->type);
        if ($type instanceof InvalidEvent) {
            return $type;
        }
        $now = $this->clock->now();

        return new Event(
            $arrived->id,
            $arrived->source,
            $type,
            $arrived->subject,
            $arrived->time ?? $now,
            Outcome::of($type, $arrived->status),
            $arrived->correlationId,
            $arrived->traceId,
            $arrived->actor,
            $now,
        );
    }
}
