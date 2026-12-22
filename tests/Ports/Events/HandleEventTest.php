<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\RecordEvent\Data\ArrivedEvent;
use App\Application\RecordEvent\Data\Recorded;
use App\Application\RecordEvent\RecordEvent;
use App\Domain\InvalidEvent;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: an event made into the use case's command (its content
 * left out but for the status, its trace read from `traceparent`), a refused event dropped, and a
 * use case that broke thrown, so the message stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testAnEventIsTheCommandWithoutItsContent(): void
    {
        $record = StandIn::giving(new Recorded(true));

        self::handler($record)(new CloudEvent(
            'e1',
            'automations',
            'automations.run.finished',
            ['id' => 'run-1', 'ruleId' => 'rule-1', 'status' => 'SUCCEEDED'],
            subject: 'run-1',
            time: new DateTimeImmutable('2026-12-14T07:00:00.5Z'),
            extensions: [
                'correlationid' => 'c1',
                'traceparent' => '00-0af7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01',
                'actor' => 'automations',
            ],
        ));

        self::assertEquals(new ArrivedEvent(
            'e1',
            'automations',
            'automations.run.finished',
            'run-1',
            new DateTimeImmutable('2026-12-14T07:00:00.5Z'),
            'SUCCEEDED',
            'c1',
            '0af7651916cd43dd8448eb211c80319c',
            'automations',
        ), $record->received());
    }

    /** @param array<string, string> $extensions */
    #[DataProvider('bareEvents')]
    public function testWhatAnEventLacksIsNull(mixed $data, array $extensions): void
    {
        $record = StandIn::giving(new Recorded(true));

        self::handler($record)(new CloudEvent('e1', 'files', 'files.file.created', $data, extensions: $extensions));

        self::assertEquals(
            new ArrivedEvent('e1', 'files', 'files.file.created', null, null, null, null, null, null),
            $record->received(),
        );
    }

    /** @return iterable<string, array{mixed, array<string, string>}> */
    public static function bareEvents(): iterable
    {
        yield 'nothing' => [null, []];
        yield 'a status that is no text' => [['status' => 3], []];
        yield 'a traceparent that is none' => [['id' => 'f1'], ['traceparent' => 'x']];
        yield 'a trace too short' => [['id' => 'f1'], ['traceparent' => '00-0af765-b7ad6b7169203331-01']];
        yield 'a trace that is no hex' => [
            ['id' => 'f1'],
            ['traceparent' => '00-zzf7651916cd43dd8448eb211c80319c-b7ad6b7169203331-01'],
        ];
    }

    public function testARefusedEventIsDropped(): void
    {
        $record = StandIn::giving(new InvalidEvent('no'));

        self::handler($record)(new CloudEvent('e1', 'files', 'created'));

        self::assertInstanceOf(ArrivedEvent::class, $record->received(), 'it was tried, and nothing threw');
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $record = StandIn::giving(new BrokenPipe(new RuntimeException('database down'), 'AddEvent'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('database down');

        self::handler($record)(new CloudEvent('e1', 'files', 'files.file.created'));
    }

    private static function handler(StandIn $record): HandleEvent
    {
        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([RecordEvent::class => $record]),
        ])->get(HandleEvent::class);
    }
}
