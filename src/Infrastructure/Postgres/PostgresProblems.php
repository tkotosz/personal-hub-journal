<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Changes;
use App\Domain\KeptProblem;
use App\Domain\Level;
use App\Domain\Problem;
use App\Domain\Problems;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/** The problems in the service's PostgreSQL database (`migrations/003-problems.sql`). */
final readonly class PostgresProblems implements Problems, ProblemsView
{
    /** how a time is written to the database: UTC, microseconds */
    private const string TIME = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private PDO $pdo)
    {
    }

    public function goingOn(): array
    {
        return $this->problems('WHERE ended_at IS NULL ORDER BY since, id', []);
    }

    public function endedSince(DateTimeImmutable $time, int $most): array
    {
        return $this->problems(
            'WHERE ended_at >= ? ORDER BY ended_at DESC, id DESC LIMIT ?',
            [$time->format(self::TIME), $most],
        );
    }

    public function checkedAt(): ?DateTimeImmutable
    {
        $row = $this->run('SELECT ' . self::utc('checked_at') . ' AS checked_at FROM alert_checks', [])
            ->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::time($row['checked_at'] ?? null) : null;
    }

    public function save(Changes $changes): void
    {
        try {
            $this->pdo->beginTransaction();
            foreach ($changes->goingOn as $kept) {
                $problem = $kept->problem;
                $this->run(
                    'UPDATE problems SET level = ?, detail = ?, alerts = ?, blinds = ? WHERE id = ?',
                    [$problem->level->value, $problem->detail, $problem->alerts, $problem->blinds, $kept->id],
                );
            }
            $at = $changes->at->format(self::TIME);
            foreach ($changes->over as $id) {
                $this->run('UPDATE problems SET ended_at = ? WHERE id = ?', [$at, $id]);
            }
            foreach ($changes->begun as $problem) {
                $this->run(
                    'INSERT INTO problems (service, title, level, detail, alerts, blinds, since)'
                    . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [
                        $problem->service,
                        $problem->title,
                        $problem->level->value,
                        $problem->detail,
                        $problem->alerts,
                        $problem->blinds,
                        $problem->since->format(self::TIME),
                    ],
                );
            }
            $this->run(
                'INSERT INTO alert_checks (checked_at) VALUES (?)'
                . ' ON CONFLICT (only_one) DO UPDATE SET checked_at = excluded.checked_at',
                [$at],
            );
            $this->pdo->commit();
        } catch (PDOException | RuntimeException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception instanceof PDOException ? self::unreachable($exception) : $exception;
        }
    }

    public function removeEndedBefore(DateTimeImmutable $time): void
    {
        $this->run('DELETE FROM problems WHERE ended_at < ?', [$time->format(self::TIME)]);
    }

    /**
     * @param list<string|int> $values
     * @return list<KeptProblem>
     * @throws RuntimeException the database is down
     */
    private function problems(string $which, array $values): array
    {
        $rows = $this->run(
            'SELECT id, service, title, level, detail, alerts, blinds, ' . self::utc('since') . ' AS since, '
            . self::utc('ended_at') . " AS ended_at FROM problems $which",
            $values,
        )->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (mixed $row): KeptProblem => self::kept(is_array($row) ? $row : []),
            $rows,
        ));
    }

    /** @param array<array-key, mixed> $row */
    private static function kept(array $row): KeptProblem
    {
        return new KeptProblem(
            self::integer($row['id'] ?? null),
            new Problem(
                self::text($row['service'] ?? null),
                self::text($row['title'] ?? null),
                Level::from(self::text($row['level'] ?? null)),
                self::text($row['detail'] ?? null),
                self::integer($row['alerts'] ?? null),
                self::time($row['since'] ?? null),
                ($row['blinds'] ?? null) === true,
            ),
            ($row['ended_at'] ?? null) === null ? null : self::time($row['ended_at']),
        );
    }

    /**
     * @param list<string|int|bool> $values
     * @throws RuntimeException the database is down
     */
    private function run(string $sql, array $values): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($values as $index => $value) {
                $statement->bindValue($index + 1, $value, match (true) {
                    is_bool($value) => PDO::PARAM_BOOL,
                    is_int($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                });
            }
            $statement->execute();

            return $statement;
        } catch (PDOException $exception) {
            throw self::unreachable($exception);
        }
    }

    private static function unreachable(PDOException $exception): RuntimeException
    {
        return new RuntimeException('The problems are unreachable: ' . $exception->getMessage(), 0, $exception);
    }

    private static function utc(string $time): string
    {
        return "to_char($time AT TIME ZONE 'UTC', " . self::TEXT . ')';
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new RuntimeException('A kept problem lacks a text');
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new RuntimeException('A kept problem lacks a number');
    }

    private static function time(mixed $value): DateTimeImmutable
    {
        $time = is_string($value)
            ? DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'))
            : false;

        return $time === false ? throw new RuntimeException('A kept problem has no time') : $time;
    }
}
