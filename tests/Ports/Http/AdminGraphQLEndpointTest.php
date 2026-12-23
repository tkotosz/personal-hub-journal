<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CountEvents\CountEvents;
use App\Application\CountEvents\ReadModel\CountQuery;
use App\Application\CountEvents\ReadModel\EventCount;
use App\Application\ListEvents\ListEvents;
use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\EventPage;
use App\Application\ListEvents\ReadModel\EventsQuery;
use App\Application\ListEvents\ReadModel\ListedEvent;
use App\Application\ListEvents\ReadModel\Order;
use App\Application\ListPastProblems\ListPastProblems;
use App\Application\ListPastProblems\ReadModel\PastProblems;
use App\Application\ListPastProblems\ReadModel\PastQuery;
use App\Application\ShowActivity\ReadModel\Activity;
use App\Application\ShowActivity\ReadModel\ActivityQuery;
use App\Application\ShowActivity\ReadModel\ServiceActivity;
use App\Application\ShowActivity\ShowActivity;
use App\Application\ShowQueues\ReadModel\Queue;
use App\Application\ShowQueues\ReadModel\QueueState;
use App\Application\ShowQueues\ReadModel\QueueStates;
use App\Application\ShowQueues\ShowQueues;
use App\Application\ShowServices\ReadModel\ServiceState;
use App\Application\ShowServices\ReadModel\ServiceStates;
use App\Application\ShowServices\ReadModel\State;
use App\Application\ShowServices\ReadModel\StatesQuery;
use App\Application\ShowServices\ShowServices;
use App\Domain\BindingPattern;
use App\Domain\KeptProblem;
use App\Domain\Level;
use App\Domain\NoAnswer;
use App\Domain\Outcome;
use App\Domain\Problem;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\Support\TestEvent;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands (the cursor a place in
 * the order of arrival), and each result and error answered in GraphQL's shape.
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testAPageOfEventsIsAnswered(): void
    {
        $event = TestEvent::of(
            'notifier',
            'notifier.notification.failed',
            'n1',
            new DateTimeImmutable('2026-12-14T08:00:00.123456Z'),
            'trace-1',
            'e1',
            actor: 'claude',
        );
        $list = StandIn::giving(new EventPage([new ListedEvent(42, $event, ['automations'])], true));

        $answer = self::send(
            '{ journalEvents { nodes { id cursor source type subject time recordedAt outcome actor receivedBy traceId '
            . 'correlationId } pageInfo { hasNextPage endCursor } } }',
            [ListEvents::class => $list],
        );

        self::assertEquals(
            new EventsQuery(EventFilter::everything(), Order::NewestFirst, 50, null),
            $list->received(),
        );
        self::assertSame(['data' => ['journalEvents' => [
            'nodes' => [[
                'id' => 'e1',
                'cursor' => 'NDI=',
                'source' => 'notifier',
                'type' => 'notifier.notification.failed',
                'subject' => 'n1',
                'time' => '2026-12-14T08:00:00.123Z',
                'recordedAt' => '2026-12-14T08:00:00.123Z',
                'outcome' => 'FAILED',
                'actor' => 'claude',
                'receivedBy' => ['automations'],
                'traceId' => 'trace-1',
                'correlationId' => null,
            ]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'NDI='],
        ]]], $answer);
    }

    public function testTheArgumentsAreTheQueryAndTheCountHasTheSameFilter(): void
    {
        $list = StandIn::giving(new EventPage([], false));
        $count = StandIn::giving(new EventCount(3));

        $answer = self::send(
            '{ journalEvents(first: 999, after: "NDI=", order: OLDEST_FIRST, filter: { sources: ["mail"], '
            . 'types: ["mail.#"], exceptTypes: ["*.searchDocument.*"], subject: "m1", traceId: "t1", '
            . 'outcome: FAILED, actors: ["owner", "claude"] }) { pageInfo { endCursor } totalCount } }',
            [ListEvents::class => $list, CountEvents::class => $count],
        );

        $filter = new EventFilter(
            ['mail'],
            [self::pattern('mail.#')],
            [self::pattern('*.searchDocument.*')],
            'm1',
            't1',
            Outcome::Failed,
            ['owner', 'claude'],
        );
        self::assertEquals(new EventsQuery($filter, Order::OldestFirst, 200, 42), $list->received());
        self::assertEquals(new CountQuery($filter), $count->received());
        self::assertSame(
            ['data' => ['journalEvents' => ['pageInfo' => ['endCursor' => null], 'totalCount' => 3]]],
            $answer,
        );
    }

    #[DataProvider('unreadableArguments')]
    public function testAnArgumentThatCannotBeReadIsAnErrorThatSaysSo(string $arguments, string $message): void
    {
        $answer = self::send("{ journalEvents($arguments) { nodes { id } } }", []);

        self::assertSame([$message], self::errors($answer));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadableArguments(): iterable
    {
        $cursor = '`after` is not a cursor of the journal';
        yield 'no base64' => ['after: "not a cursor"', $cursor];
        yield 'no number' => ['after: "YWJj"', $cursor];
        yield 'a number too long' => ['after: "' . base64_encode(str_repeat('9', 19)) . '"', $cursor];
        yield 'no pattern' => [
            'filter: { types: ["mail message"] }',
            '"mail message" is not an event type or a pattern of them',
        ];
    }

    public function testTheActivityIsAnswered(): void
    {
        $show = StandIn::giving(new Activity(new DateTimeImmutable('2026-12-14T07:55:00Z'), [
            new ServiceActivity('bills', 0, 0, 0, null),
            new ServiceActivity('notifier', 2, 3, 1, new DateTimeImmutable('2026-12-14T07:59:00Z')),
        ]));

        $answer = self::send(
            '{ journalActivity(minutes: 5) { since services { service sent received failed lastSentAt } } }',
            [ShowActivity::class => $show],
        );

        self::assertEquals(new ActivityQuery(5), $show->received());
        self::assertSame(['data' => ['journalActivity' => [
            'since' => '2026-12-14T07:55:00.000Z',
            'services' => [
                ['service' => 'bills', 'sent' => 0, 'received' => 0, 'failed' => 0, 'lastSentAt' => null],
                [
                    'service' => 'notifier',
                    'sent' => 2,
                    'received' => 3,
                    'failed' => 1,
                    'lastSentAt' => '2026-12-14T07:59:00.000Z',
                ],
            ],
        ]]], $answer);
    }

    #[DataProvider('minutes')]
    public function testTheMinutesStayWithinADay(string $arguments, int $minutes): void
    {
        $show = StandIn::giving(new Activity(new DateTimeImmutable('2026-12-14T07:55:00Z'), []));

        self::send("{ journalActivity$arguments { since } }", [ShowActivity::class => $show]);

        $query = $show->received();
        self::assertInstanceOf(ActivityQuery::class, $query);
        self::assertSame($minutes, $query->minutes);
    }

    /** @return iterable<string, array{string, int}> */
    public static function minutes(): iterable
    {
        yield 'none given' => ['', 10];
        yield 'too few' => ['(minutes: 0)', 1];
        yield 'too many' => ['(minutes: 1441)', 1440];
    }

    public function testTheQueuesAreAnswered(): void
    {
        $show = StandIn::giving(new QueueStates(new DateTimeImmutable('2026-12-14T08:00:00Z'), [
            new QueueState(new Queue('search', 12, 3, 400), true),
        ]));

        $answer = self::send(
            '{ brokerQueues { readAt queues { name waiting inProgress handled isRead } } }',
            [ShowQueues::class => $show],
        );

        self::assertSame(['data' => ['brokerQueues' => [
            'readAt' => '2026-12-14T08:00:00.000Z',
            'queues' => [
                ['name' => 'search', 'waiting' => 12, 'inProgress' => 3, 'handled' => 400, 'isRead' => true],
            ],
        ]]], $answer);
    }

    public function testABrokerThatDoesNotAnswerIsAnErrorThatSaysSo(): void
    {
        $answer = self::send(
            '{ brokerQueues { readAt } }',
            [ShowQueues::class => StandIn::giving(new NoAnswer('The message broker did not answer'))],
        );

        self::assertSame(['The message broker did not answer'], self::errors($answer));
    }

    public function testHowTheServicesAreIsAnswered(): void
    {
        $since = new DateTimeImmutable('2026-12-14T07:50:00Z');
        $kept = new KeptProblem(7, new Problem('mail', 'Failed messages', Level::Attention, 'Look', 2, $since), null);
        $show = StandIn::giving(new ServiceStates(new DateTimeImmutable('2026-12-14T07:59:00Z'), [
            new ServiceState('bills', State::Ok, null, []),
            new ServiceState('mail', State::Attention, $since, [$kept]),
        ]));

        $answer = self::send(
            '{ serviceStates { checkedAt services { service health since '
            . 'problems { id service title detail health alerts since endedAt } } } }',
            [ShowServices::class => $show],
        );

        self::assertEquals(new StatesQuery(), $show->received());
        self::assertSame(['data' => ['serviceStates' => [
            'checkedAt' => '2026-12-14T07:59:00.000Z',
            'services' => [
                ['service' => 'bills', 'health' => 'OK', 'since' => null, 'problems' => []],
                [
                    'service' => 'mail',
                    'health' => 'ATTENTION',
                    'since' => '2026-12-14T07:50:00.000Z',
                    'problems' => [[
                        'id' => '7',
                        'service' => 'mail',
                        'title' => 'Failed messages',
                        'detail' => 'Look',
                        'health' => 'ATTENTION',
                        'alerts' => 2,
                        'since' => '2026-12-14T07:50:00.000Z',
                        'endedAt' => null,
                    ]],
                ],
            ],
        ]]], $answer);
    }

    #[DataProvider('days')]
    public function testThePastProblemsAreAnsweredForUpToAMonth(string $arguments, int $days): void
    {
        $since = new DateTimeImmutable('2026-12-14T07:50:00Z');
        $end = new DateTimeImmutable('2026-12-14T07:55:00Z');
        $list = StandIn::giving(new PastProblems([
            new KeptProblem(7, new Problem('mail', 'Something broke', Level::Failing, 'Look', 1, $since), $end),
        ]));

        $answer = self::send(
            "{ pastServiceProblems$arguments { service health endedAt } }",
            [ListPastProblems::class => $list],
        );

        $query = $list->received();
        self::assertInstanceOf(PastQuery::class, $query);
        self::assertSame($days, $query->days);
        self::assertSame(['data' => ['pastServiceProblems' => [
            ['service' => 'mail', 'health' => 'FAILING', 'endedAt' => '2026-12-14T07:55:00.000Z'],
        ]]], $answer);
    }

    /** @return iterable<string, array{string, int}> */
    public static function days(): iterable
    {
        yield 'none given' => ['', 1];
        yield 'too few' => ['(days: 0)', 1];
        yield 'too many' => ['(days: 31)', 30];
    }

    #[DataProvider('queries')]
    public function testAStoreThatIsDownIsAGraphQLError(string $query): void
    {
        $down = new BrokenPipe(new RuntimeException('down'), 'FindEvents');

        $answer = self::send($query, [
            ListEvents::class => StandIn::giving($down),
            ShowActivity::class => StandIn::giving($down),
            ShowServices::class => StandIn::giving($down),
            ListPastProblems::class => StandIn::giving($down),
        ]);

        self::assertCount(1, self::errors($answer));
    }

    /** @return iterable<array{string}> */
    public static function queries(): iterable
    {
        yield ['{ journalEvents { nodes { id } } }'];
        yield ['{ journalActivity { since } }'];
        yield ['{ serviceStates { checkedAt } }'];
        yield ['{ pastServiceProblems { id } }'];
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $answer = self::send('{ _service { sdl } }', []);

        self::assertStringContainsString('type JournalEvent ', json_encode($answer, JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<class-string, StandIn> $standIns
     * @return array<array-key, mixed>
     */
    private static function send(string $query, array $standIns): array
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $answer = $container->get(Pipelines::class)
            ->run(AdminGraphQLEndpoint::class, Requests::json('/graphql/admin', ['query' => $query]));
        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);

        return is_array($json) ? $json : throw new LogicException('No JSON object');
    }

    /**
     * @param array<array-key, mixed> $answer
     * @return list<mixed>
     */
    private static function errors(array $answer): array
    {
        $errors = $answer['errors'] ?? [];

        return is_array($errors) ? array_column($errors, 'message') : [];
    }

    private static function pattern(string $pattern): BindingPattern
    {
        $read = BindingPattern::from($pattern);

        return $read instanceof BindingPattern ? $read : throw new LogicException("$pattern is no pattern");
    }
}
