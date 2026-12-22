<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ShowActivity\ReadModel\ActivityView;
use App\Domain\Catalog;
use App\Domain\Journal;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Infrastructure\InMemory\InMemoryJournal;
use App\Tests\Support\FixedClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * journal and catalog in place of PostgreSQL and the platform's file, a fixed clock, and an SQLite
 * database in memory for what only asks whether the database answers (health): what the
 * application tests (Behat calls `create()` for each scenario, behat.php), the port tests and the
 * end-to-end tests run on. No broker: nothing here takes events from one.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $journal = new InMemoryJournal();
        $catalog = new InMemoryCatalog();
        $clock = new FixedClock();

        return Kernel::boot(dirname(__DIR__), [
            Journal::class => $journal,
            JournalView::class => $journal,
            ActivityView::class => $journal,
            InMemoryCatalog::class => $catalog,
            Catalog::class => $catalog,
            FixedClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }
}
