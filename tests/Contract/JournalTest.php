<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ListEvents\ReadModel\KeptEvent;
use App\Application\ListEvents\ReadModel\Order;
use App\Application\ShowActivity\ReadModel\ActivityView;
use App\Application\ShowActivity\ReadModel\TypeActivity;
use App\Domain\BindingPattern;
use App\Domain\Event;
use App\Domain\EventType;
use App\Domain\Journal;
use App\Domain\Outcome;
use App\Infrastructure\InMemory\InMemoryJournal;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresJournal;
use App\Tests\Support\TestEvent;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory journal the application tests use and the
 * PostgreSQL one the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to the test database): each case in a schema of its own, dropped after it.
 */
final class JournalTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): (Journal&JournalView&ActivityView)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryJournal => new InMemoryJournal()];
        yield 'PostgreSQL' => [static fn (): PostgresJournal => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): (Journal&JournalView&ActivityView) $adapter */
    #[DataProvider('adapters')]
    public function testAnEventIsKeptOnceAsItWas(Closure $adapter): void
    {
        $journal = $adapter();
        $event = new Event(
            'e1',
            'automations',
            self::type('automations.run.finished'),
            'run-1',
            self::at('10:00:00.123456'),
            Outcome::Failed,
            'correlation-1',
            '0af7651916cd43dd8448eb211c80319c',
            'claude',
            self::at('10:00:01'),
        );
        $bare = TestEvent::of('files', 'files.file.created', null, self::at('10:01'), id: 'e1');

        self::assertTrue($journal->add($event));
        self::assertFalse($journal->add($event), 'the same event again');
        self::assertTrue($journal->add($bare), 'the same id from another sender is another event');

        $kept = $journal->find(EventFilter::everything(), Order::OldestFirst, null, 10);
        self::assertEquals([$event, $bare], array_map(static fn (KeptEvent $one): Event => $one->event, $kept));
    }

    /** @param Closure(): (Journal&JournalView&ActivityView) $adapter */
    #[DataProvider('adapters')]
    public function testEventsAreGivenInTheOrderTheyArrivedEitherWay(Closure $adapter): void
    {
        $journal = $adapter();
        // the first to arrive happened last
        $journal->add(TestEvent::of('mail', 'mail.message.received', 'a', self::at('12:00')));
        $journal->add(TestEvent::of('mail', 'mail.message.received', 'b', self::at('10:00')));
        $journal->add(TestEvent::of('mail', 'mail.message.received', 'c', self::at('11:00')));
        $all = EventFilter::everything();

        $newest = $journal->find($all, Order::NewestFirst, null, 2);

        self::assertSame(['c', 'b'], self::subjects($newest));
        self::assertSame(['a'], self::subjects($journal->find($all, Order::NewestFirst, $newest[1]->position, 2)));
        self::assertSame(['c'], self::subjects($journal->find($all, Order::OldestFirst, $newest[1]->position, 2)));
        self::assertSame([], $journal->find($all, Order::OldestFirst, $newest[0]->position, 2));
    }

    /**
     * @param Closure(): (Journal&JournalView&ActivityView) $adapter
     * @param list<string> $subjects
     */
    #[DataProvider('filters')]
    public function testAFilterLetsThroughAndCounts(Closure $adapter, EventFilter $filter, array $subjects): void
    {
        $journal = $adapter();
        $at = self::at('10:00');
        $journal->add(TestEvent::of('mail', 'mail.message.received', 'm', $at, 'chain-1', actor: 'system'));
        $journal->add(TestEvent::of('admin-mcp', 'admin-mcp.tool.called', 't', $at, actor: 'claude'));
        $journal->add(TestEvent::of('notifier', 'notifier.notification.failed', 'n', $at, 'chain-1', actor: 'system'));
        $journal->add(TestEvent::of('files', 'files.searchDocument.updated', 's', $at));

        self::assertSame($subjects, self::subjects($journal->find($filter, Order::OldestFirst, null, 10)));
        self::assertSame(count($subjects), $journal->count($filter));
    }

    /** @return iterable<string, array{Closure(): (Journal&JournalView&ActivityView), EventFilter, list<string>}> */
    public static function filters(): iterable
    {
        $filters = [
            'none' => [EventFilter::everything(), ['m', 't', 'n', 's']],
            'two sources' => [new EventFilter(['mail', 'files'], null, [], null, null, null, null), ['m', 's']],
            'no source at all' => [new EventFilter([], null, [], null, null, null, null), []],
            'an exact type' => [self::types('mail.message.received'), ['m']],
            'one word open' => [self::types('*.message.received', 'admin-mcp.*.called'), ['m', 't']],
            'a word is not two' => [self::types('mail.*'), []],
            'any number of words' => [self::types('mail.#', '#.called'), ['m', 't']],
            'everything' => [self::types('#'), ['m', 't', 'n', 's']],
            'no type at all' => [self::types(), []],
            'types left out' => [
                new EventFilter(
                    null,
                    null,
                    [self::pattern('*.searchDocument.*'), self::pattern('mail.#')],
                    null,
                    null,
                    null,
                    null,
                ),
                ['t', 'n'],
            ],
            'one subject' => [new EventFilter(null, null, [], 't', null, null, null), ['t']],
            'one chain' => [new EventFilter(null, null, [], null, 'chain-1', null, null), ['m', 'n']],
            'failures' => [new EventFilter(null, null, [], null, null, Outcome::Failed, null), ['n']],
            'one who did it' => [new EventFilter(null, null, [], null, null, null, ['claude']), ['t']],
            'two who did it' => [
                new EventFilter(null, null, [], null, null, null, ['claude', 'system']),
                ['m', 't', 'n'],
            ],
            'nobody at all' => [new EventFilter(null, null, [], null, null, null, []), []],
            'all at once' => [
                new EventFilter(
                    ['notifier'],
                    [self::pattern('#')],
                    [],
                    'n',
                    'chain-1',
                    Outcome::Failed,
                    ['system'],
                ),
                ['n'],
            ],
        ];
        foreach (self::adapters() as $name => [$adapter]) {
            foreach ($filters as $what => [$filter, $subjects]) {
                yield "$name, $what" => [$adapter, $filter, $subjects];
            }
        }
    }

    /** @param Closure(): (Journal&JournalView&ActivityView) $adapter */
    #[DataProvider('adapters')]
    public function testActivityIsAddedUpFromATimeOn(Closure $adapter): void
    {
        $journal = $adapter();
        $journal->add(TestEvent::of('notifier', 'notifier.notification.failed', null, self::at('09:59:59.999999')));
        $journal->add(TestEvent::of('notifier', 'notifier.notification.failed', null, self::at('10:00')));
        $journal->add(TestEvent::of('notifier', 'notifier.notification.failed', null, self::at('10:02')));
        $journal->add(TestEvent::of('files', 'files.file.created', null, self::at('10:01')));

        self::assertEquals([
            new TypeActivity('files', self::type('files.file.created'), 1, 0, self::at('10:01')),
            new TypeActivity('notifier', self::type('notifier.notification.failed'), 2, 2, self::at('10:02')),
        ], $journal->since(self::at('10:00')));
    }

    /** @param Closure(): (Journal&JournalView&ActivityView) $adapter */
    #[DataProvider('adapters')]
    public function testEventsRecordedBeforeATimeAreRemoved(Closure $adapter): void
    {
        $journal = $adapter();
        $journal->add(TestEvent::of('mail', 'mail.message.received', 'old', self::at('09:00')));
        $journal->add(TestEvent::of('mail', 'mail.message.received', 'kept', self::at('10:00')));

        self::assertSame(1, $journal->removeRecordedBefore(self::at('10:00')));
        self::assertSame(0, $journal->removeRecordedBefore(self::at('10:00')));
        self::assertSame(
            ['kept'],
            self::subjects($journal->find(EventFilter::everything(), Order::OldestFirst, null, 10)),
        );
    }

    /** @param Closure(): (Journal&JournalView&ActivityView) $adapter */
    #[DataProvider('adapters')]
    public function testEventsOfSomeTypesAreRemovedUnlessTheyFailed(Closure $adapter): void
    {
        $journal = $adapter();
        $types = [self::pattern('*.searchDocument.*'), self::pattern('notifier.#')];
        $journal->add(TestEvent::of('files', 'files.searchDocument.updated', 'old', self::at('09:00')));
        $journal->add(TestEvent::of('files', 'files.searchDocument.updated', 'recent', self::at('10:00')));
        $journal->add(TestEvent::of('files', 'files.file.created', 'other', self::at('09:00')));
        $journal->add(TestEvent::of('notifier', 'notifier.notification.failed', 'failed', self::at('09:00')));

        self::assertSame(0, $journal->removeSuccessfulRecordedBefore([], self::at('10:00')));
        self::assertSame(1, $journal->removeSuccessfulRecordedBefore($types, self::at('10:00')));
        self::assertSame(
            ['recent', 'other', 'failed'],
            self::subjects($journal->find(EventFilter::everything(), Order::OldestFirst, null, 10)),
        );
    }

    /**
     * @param list<KeptEvent> $kept
     * @return list<string|null>
     */
    private static function subjects(array $kept): array
    {
        return array_map(static fn (KeptEvent $one): ?string => $one->event->subject, $kept);
    }

    private static function types(string ...$patterns): EventFilter
    {
        return new EventFilter(
            null,
            array_values(array_map(self::pattern(...), $patterns)),
            [],
            null,
            null,
            null,
            null,
        );
    }

    private static function pattern(string $pattern): BindingPattern
    {
        $read = BindingPattern::from($pattern);

        return $read instanceof BindingPattern ? $read : throw new LogicException("$pattern is no pattern");
    }

    private static function type(string $type): EventType
    {
        $read = EventType::from($type);

        return $read instanceof EventType ? $read : throw new LogicException("$type is no type");
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-14T{$time}Z");
    }

    private static function postgres(): PostgresJournal
    {
        $url = getenv('TEST_DATABASE_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('TEST_DATABASE_URL is not set');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
        self::$pdo->exec('CREATE SCHEMA contract_test');
        self::$pdo->exec('SET search_path TO contract_test');
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresJournal(self::$pdo);
    }
}
