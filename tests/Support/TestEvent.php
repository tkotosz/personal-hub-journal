<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Event;
use App\Domain\EventType;
use App\Domain\Outcome;
use DateTimeImmutable;
use LogicException;

/** A valid event for a test: recorded when it happened, its id made from the count. */
final class TestEvent
{
    private static int $count = 0;

    private function __construct()
    {
    }

    /** @param non-empty-string|null $id */
    public static function of(
        string $source,
        string $type,
        ?string $subject,
        DateTimeImmutable $at,
        ?string $traceId = null,
        ?string $id = null,
        ?string $status = null,
        ?string $actor = null,
    ): Event {
        $read = EventType::from($type);
        if (!$read instanceof EventType || $source === '') {
            throw new LogicException("The test's event is not valid: $source $type");
        }

        return new Event(
            $id ?? 'e' . ++self::$count,
            $source,
            $read,
            $subject,
            $at,
            Outcome::of($read, $status),
            null,
            $traceId,
            $actor,
            $at,
        );
    }
}
