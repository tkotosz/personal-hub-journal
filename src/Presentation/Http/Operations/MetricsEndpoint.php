<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ListEvents\ReadModel\Order;
use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Catalog;
use App\Domain\Service;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `journal_…`, read from the
 * journal at each scrape: the last event's place in the journal, and when it was recorded (the
 * worker standing still shows as a time that does not move). Both are the newest event's: counting
 * the events would read them all, four times a minute. And the services that should be running, as
 * the platform's catalog says: the alert "Service gone" compares them with the ones measured. The
 * label is `service`, as in the alerts.
 */
final readonly class MetricsEndpoint
{
    public function __construct(
        private JournalView $journal,
        private ProblemsView $problems,
        private Catalog $catalog,
        private Respond $respond,
    ) {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        $newest = $this->journal->find(EventFilter::everything(), Order::NewestFirst, null, 1)[0] ?? null;

        return implode("\n", [
            '# HELP journal_last_position The newest event\'s place in the order of arrival.',
            '# TYPE journal_last_position gauge',
            'journal_last_position ' . ($newest === null ? 0 : $newest->position),
            '# HELP journal_last_recorded_timestamp_seconds When the newest event was recorded (Unix time; 0: none).',
            '# TYPE journal_last_recorded_timestamp_seconds gauge',
            'journal_last_recorded_timestamp_seconds '
                . ($newest === null ? 0 : $newest->event->recordedAt->getTimestamp()),
            '# HELP journal_alerts_checked_timestamp_seconds When the alerts last answered (Unix time; 0: never).',
            '# TYPE journal_alerts_checked_timestamp_seconds gauge',
            'journal_alerts_checked_timestamp_seconds ' . ($this->problems->checkedAt()?->getTimestamp() ?? 0),
            '# HELP journal_expected_service A service that should be running, by the platform\'s catalog.',
            '# TYPE journal_expected_service gauge',
            ...array_map(
                static fn (Service $service): string => "journal_expected_service{service=\"$service->name\"} 1",
                $this->catalog->services(),
            ),
        ]) . "\n";
    }
}
