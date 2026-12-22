<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\BindingPattern;
use App\Domain\EventType;
use App\Domain\InvalidPattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which types a pattern matches, as RabbitMQ's topic exchange decides it. */
final class BindingPatternTest extends TestCase
{
    #[DataProvider('patterns')]
    public function testMatches(string $pattern, string $type, bool $matches): void
    {
        $pattern = BindingPattern::from($pattern);
        $type = EventType::from($type);

        self::assertInstanceOf(BindingPattern::class, $pattern);
        self::assertInstanceOf(EventType::class, $type);
        self::assertSame($matches, $pattern->matches($type));
    }

    /** @return iterable<array{string, string, bool}> */
    public static function patterns(): iterable
    {
        yield ['files.file.created', 'files.file.created', true];
        yield ['files.file.created', 'files.file.moved', false];
        yield ['files.file', 'files.file.created', false];
        yield ['files.file.created', 'files.file', false];
        yield ['*.file.*', 'files.file.created', true];
        yield ['*.*', 'files.file.created', false];
        yield ['#', 'files.file.created', true];
        yield ['files.#', 'files.file.created', true];
        yield ['files.file.created.#', 'files.file.created', true];
        yield ['#.created', 'files.file.created', true];
        yield ['#.moved', 'files.file.created', false];
        yield ['files.#.created', 'files.created', true];
        yield ['files.#.created', 'files.a.b.c.created', true];
        yield ['#.*', 'files.created', true];
        yield ['#.a.#.b', 'x.a.y.a.b', true];
    }

    public function testWhatIsNoPattern(): void
    {
        self::assertEquals(new InvalidPattern('files.file created'), BindingPattern::from('files.file created'));
        self::assertEquals(new InvalidPattern('files..created'), BindingPattern::from('files..created'));
        self::assertEquals(new InvalidPattern('files.f*'), BindingPattern::from('files.f*'));
        self::assertEquals(new InvalidPattern(''), BindingPattern::from(''));
    }

    #[DataProvider('namings')]
    public function testWhetherItNamesSomething(string $pattern, bool $names): void
    {
        $pattern = BindingPattern::from($pattern);

        self::assertInstanceOf(BindingPattern::class, $pattern);
        self::assertSame($names, $pattern->namesSomething());
    }

    /** @return iterable<array{string, bool}> */
    public static function namings(): iterable
    {
        yield ['#', false];
        yield ['*.*.*', false];
        yield ['*.#', false];
        yield ['*.*.created', true];
        yield ['files.#', true];
    }

    public function testEquality(): void
    {
        $one = BindingPattern::from('files.*');
        $same = BindingPattern::from('files.*');
        $other = BindingPattern::from('files.#');

        self::assertInstanceOf(BindingPattern::class, $one);
        self::assertInstanceOf(BindingPattern::class, $same);
        self::assertInstanceOf(BindingPattern::class, $other);
        self::assertTrue($one->equals($same));
        self::assertFalse($one->equals($other));
        self::assertSame('files.*', $one->asString());
    }
}
