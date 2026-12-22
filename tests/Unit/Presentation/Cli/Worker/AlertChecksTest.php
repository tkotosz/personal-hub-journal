<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Cli\Worker;

use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Alerts;
use App\Infrastructure\InMemory\InMemoryAlerts;
use App\Presentation\Cli\Worker\AlertChecks;
use App\Tests\Support\FixedClock;
use App\Tests\TestContainer;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;

/** When the worker looks at the alerts, and what it logs of it. */
final class AlertChecksTest extends TestCase
{
    public function testItLooksAtOnceAndThenOnceAMinute(): void
    {
        $container = TestContainer::create();
        $clock = $container->get(FixedClock::class);
        $view = $container->get(ProblemsView::class);
        $checks = new AlertChecks($container->get(Pipelines::class), new Logger('test', [new TestHandler()]));
        $start = $clock->now;

        $checks->whenDue(1000);
        self::assertEquals($start, $view->checkedAt());

        $clock->now = $start->modify('+59 seconds');
        $checks->whenDue(1059);
        self::assertEquals($start, $view->checkedAt());

        $clock->now = $start->modify('+60 seconds');
        $checks->whenDue(1060);
        self::assertEquals($clock->now, $view->checkedAt());
    }

    public function testASilenceIsLoggedWhenItBeginsChangesAndEnds(): void
    {
        $log = new TestHandler();
        $answers = ['Grafana answered 503', 'Grafana answered 503', 'Grafana did not answer', null, null];
        $alerts = new InMemoryAlerts();
        $pipelines = TestContainer::create([Alerts::class => $alerts])->get(Pipelines::class);
        $checks = new AlertChecks($pipelines, new Logger('test', [$log]));
        foreach ($answers as $minute => $reason) {
            $reason === null ? $alerts->answerAgain() : $alerts->fallSilent($reason);
            $checks->whenDue($minute * 60);
        }

        self::assertSame(
            ['Grafana answered 503', 'Grafana did not answer', null],
            array_map(static fn (LogRecord $record): mixed => $record->context['reason'] ?? null, $log->getRecords()),
        );
    }
}
