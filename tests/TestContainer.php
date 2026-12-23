<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ShowActivity\ReadModel\ActivityView;
use App\Application\ShowQueues\ReadModel\QueuesView;
use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Alerts;
use App\Domain\Catalog;
use App\Domain\Journal;
use App\Domain\Problems;
use App\Infrastructure\InMemory\InMemoryAlerts;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Infrastructure\InMemory\InMemoryJournal;
use App\Infrastructure\InMemory\InMemoryProblems;
use App\Infrastructure\InMemory\InMemoryQueues;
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
 * journal, problems, alerts, queues and catalog in place of PostgreSQL, Grafana, RabbitMQ and the
 * platform's file, a fixed clock, and an SQLite database in memory for what only
 * asks whether the database answers (health): what the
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
        $problems = new InMemoryProblems();
        $alerts = new InMemoryAlerts();
        $queues = new InMemoryQueues();
        $clock = new FixedClock();

        return Kernel::boot(dirname(__DIR__), [
            Journal::class => $journal,
            JournalView::class => $journal,
            ActivityView::class => $journal,
            Problems::class => $problems,
            ProblemsView::class => $problems,
            InMemoryAlerts::class => $alerts,
            Alerts::class => $alerts,
            InMemoryCatalog::class => $catalog,
            Catalog::class => $catalog,
            InMemoryQueues::class => $queues,
            QueuesView::class => $queues,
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
