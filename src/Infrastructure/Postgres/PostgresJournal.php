<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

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
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/** The journal in the service's PostgreSQL database (`migrations/`). */
final readonly class PostgresJournal implements Journal, JournalView, ActivityView
{
    /** how a time is written to the database: UTC, microseconds */
    private const string TIME = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private PDO $pdo)
    {
    }

    public function add(Event $event): bool
    {
        return $this->run(
            'INSERT INTO events'
            . ' (id, source, type, subject, time, outcome, correlation_id, trace_id, actor, recorded_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (source, id) DO NOTHING',
            [
                $event->id,
                $event->source,
                $event->type->asString(),
                $event->subject,
                $event->time->format(self::TIME),
                $event->outcome->value,
                $event->correlationId,
                $event->traceId,
                $event->actor,
                $event->recordedAt->format(self::TIME),
            ],
        )->rowCount() > 0;
    }

    public function removeRecordedBefore(DateTimeImmutable $time): int
    {
        return $this->run('DELETE FROM events WHERE recorded_at < ?', [$time->format(self::TIME)])->rowCount();
    }

    public function removeSuccessfulRecordedBefore(array $types, DateTimeImmutable $time): int
    {
        [$conditions, $values] = self::where(new EventFilter(null, $types, [], null, null, Outcome::Ok, null));

        return $this->run(
            'DELETE FROM events' . self::conditions(['recorded_at < ?', ...$conditions]),
            [$time->format(self::TIME), ...$values],
        )->rowCount();
    }

    public function find(EventFilter $filter, Order $order, ?int $after, int $most): array
    {
        [$conditions, $values] = self::where($filter);
        if ($after !== null) {
            $conditions[] = $order === Order::NewestFirst ? 'seq < ?' : 'seq > ?';
            $values[] = $after;
        }
        $rows = $this->rows(
            'SELECT seq, id, source, type, subject, outcome, correlation_id, trace_id, actor, '
            . self::utc('time') . ' AS time, ' . self::utc('recorded_at') . ' AS recorded_at FROM events'
            . self::conditions($conditions)
            . ' ORDER BY seq ' . ($order === Order::NewestFirst ? 'DESC' : 'ASC') . ' LIMIT ?',
            [...$values, $most],
        );

        return array_map(self::kept(...), $rows);
    }

    public function count(EventFilter $filter): int
    {
        [$conditions, $values] = self::where($filter);
        $rows = $this->rows('SELECT COUNT(*) AS events FROM events' . self::conditions($conditions), $values);

        return self::integer($rows[0]['events'] ?? null);
    }

    public function since(DateTimeImmutable $time): array
    {
        $rows = $this->rows(
            "SELECT source, type, COUNT(*) AS events, COUNT(*) FILTER (WHERE outcome = 'FAILED') AS failed, "
            . self::utc('MAX(recorded_at)') . ' AS last_at FROM events WHERE recorded_at >= ?'
            . ' GROUP BY source, type ORDER BY source, type',
            [$time->format(self::TIME)],
        );

        return array_map(static fn (array $row): TypeActivity => new TypeActivity(
            self::text($row['source'] ?? null),
            self::type($row['type'] ?? null),
            self::integer($row['events'] ?? null),
            self::integer($row['failed'] ?? null),
            self::time($row['last_at'] ?? null),
        ), $rows);
    }

    /** @return array{list<string>, list<string|int>} the filter's conditions, and their values in order */
    private static function where(EventFilter $filter): array
    {
        $conditions = [];
        $values = [];
        if ($filter->sources !== null) {
            $conditions[] = self::in('source', $filter->sources);
            array_push($values, ...$filter->sources);
        }
        if ($filter->types !== null) {
            $matching = array_map(self::regex(...), $filter->types);
            $conditions[] = $matching === []
                ? 'FALSE'
                : '(' . implode(' OR ', array_fill(0, count($matching), "'.' || type ~ ?")) . ')';
            array_push($values, ...$matching);
        }
        foreach ($filter->exceptTypes as $pattern) {
            $conditions[] = "'.' || type !~ ?";
            $values[] = self::regex($pattern);
        }
        if ($filter->subject !== null) {
            $conditions[] = 'subject = ?';
            $values[] = $filter->subject;
        }
        if ($filter->traceId !== null) {
            $conditions[] = 'trace_id = ?';
            $values[] = $filter->traceId;
        }
        if ($filter->outcome !== null) {
            $conditions[] = 'outcome = ?';
            $values[] = $filter->outcome->value;
        }
        if ($filter->actors !== null) {
            $conditions[] = self::in('actor', $filter->actors);
            array_push($values, ...$filter->actors);
        }

        return [$conditions, $values];
    }

    /** @param list<string> $values */
    private static function in(string $column, array $values): string
    {
        return $values === []
            ? 'FALSE'
            : "$column IN (" . implode(', ', array_fill(0, count($values), '?')) . ')';
    }

    /** @param list<string> $conditions */
    private static function conditions(array $conditions): string
    {
        return $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
    }

    /**
     * The pattern as a regular expression for a type with a dot in front, so that every word is a
     * dot and its letters (a pattern's words hold no character that means anything in one).
     */
    private static function regex(BindingPattern $pattern): string
    {
        $words = array_map(static fn (string $word): string => match ($word) {
            '*' => '\.[^.]+',
            '#' => '(\.[^.]+)*',
            default => "\\.$word",
        }, explode('.', $pattern->asString()));

        return '^' . implode('', $words) . '$';
    }

    /** @param array<array-key, mixed> $row */
    private static function kept(array $row): KeptEvent
    {
        return new KeptEvent(self::integer($row['seq'] ?? null), new Event(
            self::text($row['id'] ?? null),
            self::text($row['source'] ?? null),
            self::type($row['type'] ?? null),
            self::textOrNull($row['subject'] ?? null),
            self::time($row['time'] ?? null),
            Outcome::from(self::text($row['outcome'] ?? null)),
            self::textOrNull($row['correlation_id'] ?? null),
            self::textOrNull($row['trace_id'] ?? null),
            self::textOrNull($row['actor'] ?? null),
            self::time($row['recorded_at'] ?? null),
        ));
    }

    /**
     * @param list<string|int|null> $values
     * @throws RuntimeException the database is down
     */
    private function run(string $sql, array $values): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $index => $value) {
                $statement->bindValue($index + 1, $value, match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_int($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                });
            }
            $statement->execute();

            return $statement;
        } catch (PDOException $exception) {
            throw new RuntimeException('The journal is unreachable: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param list<string|int|null> $values
     * @return list<array<array-key, mixed>>
     * @throws RuntimeException the database is down
     */
    private function rows(string $sql, array $values): array
    {
        $rows = [];
        foreach ($this->run($sql, $values)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = is_array($row) ? $row : [];
        }

        return $rows;
    }

    private static function utc(string $time): string
    {
        return "to_char($time AT TIME ZONE 'UTC', " . self::TEXT . ')';
    }

    private static function type(mixed $value): EventType
    {
        $type = EventType::from(self::text($value));

        return $type instanceof EventType ? $type : throw new RuntimeException('A kept event has no type');
    }

    /** @return non-empty-string */
    private static function text(mixed $value): string
    {
        return is_string($value) && $value !== ''
            ? $value
            : throw new RuntimeException('A kept event lacks a value it must have');
    }

    private static function textOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new RuntimeException('The journal gave no number');
    }

    private static function time(mixed $value): DateTimeImmutable
    {
        $time = is_string($value)
            ? DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'))
            : false;

        return $time === false ? throw new RuntimeException('A kept event has no time') : $time;
    }
}
