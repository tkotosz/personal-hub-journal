<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\RecordEvent;

use App\Application\RecordEvent\Component\ReadEvent;
use App\Application\RecordEvent\Data\ArrivedEvent;
use App\Domain\Event;
use App\Domain\InvalidEvent;
use App\Tests\Support\FixedClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The event kept made from the one that arrived: its times, and the bounds of its names. */
final class ReadEventTest extends TestCase
{
    public function testItHappenedWhenItSaysAndWasRecordedNow(): void
    {
        $time = new DateTimeImmutable('2026-12-14T07:00:00Z');

        $event = new ReadEvent(new FixedClock())(self::arrived('e1', 'files', $time));

        self::assertInstanceOf(Event::class, $event);
        self::assertEquals($time, $event->time);
        self::assertEquals(new FixedClock()->now, $event->recordedAt);
        self::assertSame(
            ['report', 'c1', 't1', 'claude'],
            [$event->subject, $event->correlationId, $event->traceId, $event->actor],
        );
    }

    public function testWithoutATimeItHappenedAsItArrived(): void
    {
        $event = new ReadEvent(new FixedClock())(self::arrived('e1', 'files', null));

        self::assertInstanceOf(Event::class, $event);
        self::assertEquals(new FixedClock()->now, $event->time);
    }

    #[DataProvider('names')]
    public function testTheBoundsOfItsNames(string $id, string $source, bool $valid): void
    {
        $event = new ReadEvent(new FixedClock())(self::arrived($id, $source, null));

        self::assertSame($valid, !$event instanceof InvalidEvent);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function names(): iterable
    {
        yield 'the longest' => [str_repeat('a', 255), str_repeat('b', 255), true];
        yield 'no id' => ['', 'files', false];
        yield 'an id too long' => [str_repeat('a', 256), 'files', false];
        yield 'no source' => ['e1', '', false];
        yield 'a source too long' => ['e1', str_repeat('b', 256), false];
    }

    private static function arrived(string $id, string $source, ?DateTimeImmutable $time): ArrivedEvent
    {
        return new ArrivedEvent($id, $source, 'files.file.created', 'report', $time, null, 'c1', 't1', 'claude');
    }
}
