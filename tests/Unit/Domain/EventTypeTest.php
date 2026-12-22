<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\EventType;
use App\Domain\InvalidEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What is an event type, and what is not. */
final class EventTypeTest extends TestCase
{
    #[DataProvider('types')]
    public function testAType(string $type, string $action): void
    {
        $read = EventType::from($type);

        self::assertInstanceOf(EventType::class, $read);
        self::assertSame($type, $read->asString());
        self::assertSame($action, $read->action());
        self::assertTrue($read->equals($read));
    }

    /** @return iterable<array{string, string}> */
    public static function types(): iterable
    {
        yield ['files.file.created', 'created'];
        yield ['admin-mcp.tool.called', 'called'];
        yield ['a.b', 'b'];
        yield [str_repeat('a', 253) . '.b', 'b'];
    }

    #[DataProvider('others')]
    public function testNoType(string $type): void
    {
        self::assertInstanceOf(InvalidEvent::class, EventType::from($type));
    }

    /** @return iterable<array{string}> */
    public static function others(): iterable
    {
        yield [''];
        yield ['created'];
        yield ['files..created'];
        yield ['files.file.'];
        yield ['files.file created'];
        yield ['files.*.created'];
        yield ["files.file.created\n"];
        yield [str_repeat('a', 254) . '.b'];
    }

    public function testTwoTypesDiffer(): void
    {
        $one = EventType::from('a.b');
        $other = EventType::from('a.c');

        self::assertInstanceOf(EventType::class, $one);
        self::assertInstanceOf(EventType::class, $other);
        self::assertFalse($one->equals($other));
    }
}
