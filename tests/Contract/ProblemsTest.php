<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Changes;
use App\Domain\KeptProblem;
use App\Domain\Level;
use App\Domain\Problem;
use App\Domain\Problems;
use App\Infrastructure\InMemory\InMemoryProblems;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresProblems;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the problems in memory the application tests use and the
 * PostgreSQL ones the service runs on (`TEST_DATABASE_URL`, as in JournalTest).
 */
final class ProblemsTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): (Problems&ProblemsView)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryProblems => new InMemoryProblems()];
        yield 'PostgreSQL' => [static fn (): PostgresProblems => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS problems_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): (Problems&ProblemsView) $adapter */
    #[DataProvider('adapters')]
    public function testAProblemIsKeptFromItsStartToItsEnd(Closure $adapter): void
    {
        $problems = $adapter();
        self::assertNull($problems->checkedAt(), 'never checked');
        self::assertSame([], $problems->goingOn());

        $mail = new Problem('mail', 'Something broke', Level::Failing, 'A step threw', 3, self::at('10:00:00.5'));
        $blind = new Problem('collector', 'Blind', Level::Attention, '', 1, self::at('09:00'), true);
        $problems->save(new Changes(self::at('10:01'), [$mail, $blind], [], []));
        $kept = $problems->goingOn();

        self::assertEquals([$blind, $mail], array_map(self::problem(...), $kept), 'the longest first');
        self::assertEquals(self::at('10:01'), $problems->checkedAt());

        $worse = new Problem('mail', 'Something broke', Level::Attention, 'Again', 5, self::at('10:00:00.5'), true);
        $problems->save(new Changes(
            self::at('10:02'),
            [],
            [new KeptProblem($kept[1]->id, $worse, null)],
            [$kept[0]->id],
        ));

        self::assertEquals([new KeptProblem($kept[1]->id, $worse, null)], $problems->goingOn());
        self::assertEquals(
            [new KeptProblem($kept[0]->id, $blind, self::at('10:02'))],
            $problems->endedSince(self::at('10:02'), 10),
        );
        self::assertSame([], $problems->endedSince(self::at('10:03'), 10));
        self::assertEquals(self::at('10:02'), $problems->checkedAt());
    }

    /** @param Closure(): (Problems&ProblemsView) $adapter */
    #[DataProvider('adapters')]
    public function testThoseThatAreOverAreGivenTheLastFirstAndRemovedWhenOld(Closure $adapter): void
    {
        $problems = $adapter();
        foreach (['a' => '10:00', 'b' => '11:00', 'c' => '12:00'] as $service => $end) {
            $problem = new Problem($service, 'Something broke', Level::Failing, '', 1, self::at('09:00'));
            $problems->save(new Changes(self::at('09:00'), [$problem], [], []));
            $problems->save(new Changes(self::at($end), [], [], [$problems->goingOn()[0]->id]));
        }
        $again = new Problem('a', 'Something broke', Level::Failing, '', 1, self::at('12:30'));
        $problems->save(new Changes(self::at('12:30'), [$again], [], []));

        self::assertSame(['c', 'b'], self::services($problems->endedSince(self::at('10:00'), 2)));

        $problems->removeEndedBefore(self::at('11:00'));

        self::assertSame(['c', 'b'], self::services($problems->endedSince(self::at('00:00'), 10)));
        self::assertSame(['a'], self::services($problems->goingOn()), 'one going on stays');
    }

    public function testAReadingIsKeptWholeOrNotAtAll(): void
    {
        $problems = self::postgres();
        $one = new Problem('mail', 'Something broke', Level::Failing, '', 1, self::at('10:00'));

        try {
            // the same problem twice: the second is refused
            $problems->save(new Changes(self::at('10:01'), [$one, $one], [], []));
            self::fail('It was kept');
        } catch (RuntimeException) {
            self::assertSame([], $problems->goingOn());
            self::assertNull($problems->checkedAt());
        }
    }

    private static function problem(KeptProblem $kept): Problem
    {
        return $kept->problem;
    }

    /**
     * @param list<KeptProblem> $problems
     * @return list<string>
     */
    private static function services(array $problems): array
    {
        return array_map(static fn (KeptProblem $kept): string => $kept->problem->service, $problems);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-14T{$time}Z");
    }

    private static function postgres(): PostgresProblems
    {
        $url = getenv('TEST_DATABASE_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('TEST_DATABASE_URL is not set');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec('DROP SCHEMA IF EXISTS problems_test CASCADE');
        self::$pdo->exec('CREATE SCHEMA problems_test');
        self::$pdo->exec('SET search_path TO problems_test');
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresProblems(self::$pdo);
    }
}
