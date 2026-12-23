<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\CountEvents\CountEvents;
use App\Application\CountEvents\ReadModel\CountQuery;
use App\Application\ListEvents\ListEvents;
use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\EventsQuery;
use App\Application\ListEvents\ReadModel\ListedEvent;
use App\Application\ListEvents\ReadModel\Order;
use App\Application\ListPastProblems\ListPastProblems;
use App\Application\ListPastProblems\ReadModel\PastQuery;
use App\Application\ShowActivity\ReadModel\ActivityQuery;
use App\Application\ShowActivity\ReadModel\ServiceActivity;
use App\Application\ShowActivity\ShowActivity;
use App\Application\ShowQueues\ReadModel\QueuesQuery;
use App\Application\ShowQueues\ReadModel\QueueState;
use App\Application\ShowQueues\ShowQueues;
use App\Application\ShowServices\ReadModel\ServiceState;
use App\Application\ShowServices\ReadModel\StatesQuery;
use App\Application\ShowServices\ShowServices;
use App\Domain\BindingPattern;
use App\Domain\InvalidPattern;
use App\Domain\KeptProblem;
use App\Domain\NoAnswer;
use App\Domain\Outcome;
use DateTimeImmutable;
use DateTimeZone;
use GraphQL\Error\UserError;
use RuntimeException;
use Safe\Exceptions\UrlException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\base64_decode;
use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. A store that is down (a `BrokenPipe`) is a GraphQL
 * error, and so is an argument that can't be read (a query has no `userErrors`). The cursor is the
 * event's place in the order of arrival, base64-encoded: opaque to clients.
 */
final class AdminSubgraph
{
    private const int MOST = 200;
    private const int A_DAY = 1440;
    private const int A_MONTH = 30;

    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.journalEvents' => fn (mixed $root, array $args): array => $this->events($args),
                'Query.journalActivity' => fn (mixed $root, array $args): array => $this->activity($args),
                'Query.serviceStates' => fn (): array => $this->states(),
                'Query.pastServiceProblems' => fn (mixed $root, array $args): array => $this->pastProblems($args),
                'Query.brokerQueues' => fn (): array => $this->queues(),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function events(array $args): array
    {
        $filter = self::filter(is_array($args['filter'] ?? null) ? $args['filter'] : []);
        $page = $this->pipelines->run(ListEvents::class, new EventsQuery(
            $filter,
            ($args['order'] ?? null) === 'OLDEST_FIRST' ? Order::OldestFirst : Order::NewestFirst,
            max(1, min(self::MOST, is_int($args['first'] ?? null) ? $args['first'] : 50)),
            self::position($args['after'] ?? null),
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The journal could not be read', 0, $page->exception);
        }
        $last = $page->events === [] ? null : $page->events[count($page->events) - 1];

        return [
            'nodes' => array_map(self::event(...), $page->events),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : self::cursor($last->position),
            ],
            // called only when the query asks for it
            'totalCount' => fn (): int => $this->count($filter),
        ];
    }

    private function count(EventFilter $filter): int
    {
        $counted = $this->pipelines->run(CountEvents::class, new CountQuery($filter));
        if ($counted instanceof BrokenPipe) {
            throw new RuntimeException('The journal could not be read', 0, $counted->exception);
        }

        return $counted->count;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function activity(array $args): array
    {
        $minutes = max(1, min(self::A_DAY, is_int($args['minutes'] ?? null) ? $args['minutes'] : 10));
        $activity = $this->pipelines->run(ShowActivity::class, new ActivityQuery($minutes));
        if ($activity instanceof BrokenPipe) {
            throw new RuntimeException('The activity could not be read', 0, $activity->exception);
        }

        return [
            'since' => self::time($activity->since),
            'services' => array_map(static fn (ServiceActivity $service): array => [
                'service' => $service->service,
                'sent' => $service->sent,
                'received' => $service->received,
                'failed' => $service->failed,
                'lastSentAt' => $service->lastSentAt === null ? null : self::time($service->lastSentAt),
            ], $activity->services),
        ];
    }

    /** @return array<string, mixed> */
    private function states(): array
    {
        $states = $this->pipelines->run(ShowServices::class, new StatesQuery());
        if ($states instanceof BrokenPipe) {
            throw new RuntimeException('How the services are could not be read', 0, $states->exception);
        }

        return [
            'checkedAt' => $states->checkedAt === null ? null : self::time($states->checkedAt),
            'services' => array_map(static fn (ServiceState $service): array => [
                'service' => $service->service,
                'health' => strtoupper($service->state->name),
                'since' => $service->since === null ? null : self::time($service->since),
                'problems' => array_map(self::problem(...), $service->problems),
            ], $states->services),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function pastProblems(array $args): array
    {
        $days = max(1, min(self::A_MONTH, is_int($args['days'] ?? null) ? $args['days'] : 1));
        $past = $this->pipelines->run(ListPastProblems::class, new PastQuery($days));
        if ($past instanceof BrokenPipe) {
            throw new RuntimeException('The past problems could not be read', 0, $past->exception);
        }

        return array_map(self::problem(...), $past->problems);
    }

    /** @return array<string, mixed> */
    private function queues(): array
    {
        $states = $this->pipelines->run(ShowQueues::class, new QueuesQuery());
        if ($states instanceof NoAnswer) {
            throw new UserError($states->reason);
        }
        if ($states instanceof BrokenPipe) {
            throw new RuntimeException('The queues could not be read', 0, $states->exception);
        }

        return [
            'readAt' => self::time($states->readAt),
            'queues' => array_map(static fn (QueueState $state): array => [
                'name' => $state->queue->name,
                'waiting' => $state->queue->waiting,
                'inProgress' => $state->queue->inProgress,
                'handled' => $state->queue->handled,
                'isRead' => $state->isRead,
            ], $states->queues),
        ];
    }

    /** @return array<string, mixed> */
    private static function problem(KeptProblem $kept): array
    {
        return [
            'id' => (string) $kept->id,
            'service' => $kept->problem->service,
            'title' => $kept->problem->title,
            'detail' => $kept->problem->detail,
            'health' => $kept->problem->level->value,
            'alerts' => $kept->problem->alerts,
            'since' => self::time($kept->problem->since),
            'endedAt' => $kept->endedAt === null ? null : self::time($kept->endedAt),
        ];
    }

    /** @return array<string, mixed> */
    private static function event(ListedEvent $listed): array
    {
        $event = $listed->event;

        return [
            'id' => $event->id,
            'cursor' => self::cursor($listed->position),
            'source' => $event->source,
            'type' => $event->type->asString(),
            'subject' => $event->subject,
            'time' => self::time($event->time),
            'recordedAt' => self::time($event->recordedAt),
            'outcome' => $event->outcome->value,
            'actor' => $event->actor,
            'receivedBy' => $listed->receivedBy,
            'traceId' => $event->traceId,
            'correlationId' => $event->correlationId,
        ];
    }

    /** @param array<array-key, mixed> $filter */
    private static function filter(array $filter): EventFilter
    {
        return new EventFilter(
            self::strings($filter['sources'] ?? null),
            self::patterns($filter['types'] ?? null),
            self::patterns($filter['exceptTypes'] ?? null) ?? [],
            is_string($filter['subject'] ?? null) ? $filter['subject'] : null,
            is_string($filter['traceId'] ?? null) ? $filter['traceId'] : null,
            is_string($filter['outcome'] ?? null) ? Outcome::from($filter['outcome']) : null,
            self::strings($filter['actors'] ?? null),
        );
    }

    /** @return list<BindingPattern>|null */
    private static function patterns(mixed $value): ?array
    {
        $strings = self::strings($value);

        return $strings === null ? null : array_map(static function (string $string): BindingPattern {
            $pattern = BindingPattern::from($string);

            return $pattern instanceof InvalidPattern
                ? throw new UserError("\"$string\" is not an event type or a pattern of them")
                : $pattern;
        }, $strings);
    }

    /** @return list<string>|null */
    private static function strings(mixed $value): ?array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : null;
    }

    private static function cursor(int $position): string
    {
        return base64_encode((string) $position);
    }

    private static function position(mixed $cursor): ?int
    {
        if (!is_string($cursor)) {
            return null;
        }
        try {
            $position = base64_decode($cursor, true);
        } catch (UrlException) {
            $position = '';
        }

        // longer digits would not fit the number a position is
        return ctype_digit($position) && strlen($position) <= 18
            ? (int) $position
            : throw new UserError('`after` is not a cursor of the journal');
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
