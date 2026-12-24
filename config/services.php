<?php

declare(strict_types=1);

use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ShowActivity\ReadModel\ActivityView;
use App\Application\ShowQueues\ReadModel\QueuesView;
use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Domain\Alerts;
use App\Domain\Catalog;
use App\Domain\Journal;
use App\Domain\Problems;
use App\Infrastructure\Grafana\GrafanaAlerts;
use App\Infrastructure\Platform\PlatformCatalog;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresJournal;
use App\Infrastructure\Postgres\PostgresProblems;
use App\Infrastructure\RabbitMq\RabbitMqQueues;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\CloudEventsOutbox\SystemClock;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database and the message broker (the broker only for the worker and the migrations)
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    AMQPChannel::class => static fn (Container $c): AMQPChannel => AmqpUrl::channel(
        $required($c, 'MESSAGE_BROKER_URL'),
    ),

    // the events, in PostgreSQL
    Journal::class => PostgresJournal::class,
    JournalView::class => PostgresJournal::class,
    ActivityView::class => PostgresJournal::class,
    Problems::class => PostgresProblems::class,
    ProblemsView::class => PostgresProblems::class,
    ClockInterface::class => SystemClock::class,

    // the platform's alerts, from Grafana: its address and a read-only token are the owner's
    // connection (public/connections.yaml), asked for with the service's token. HTTP clients
    // without a logger: tokens travel in their headers
    Alerts::class => static fn (Container $c): Alerts => new GrafanaAlerts(
        HttpClient::create(),
        new Connections(
            HttpClient::create(),
            $required($c, 'SERVICE_TOKEN'),
            $c->get(ClockInterface::class),
            $c->get(Environment::class)->variable('CONNECTIONS_URL') ?? 'http://connections:8080',
        ),
        $c->get(ClockInterface::class),
    ),

    // how busy the message broker's queues are, from the numbers RabbitMQ measures
    QueuesView::class => static fn (Container $c): QueuesView => new RabbitMqQueues(
        HttpClient::create(),
        $c->get(Environment::class)->variable('MESSAGE_BROKER_METRICS_URL') ?? 'http://message-broker:15692',
    ),

    // the running services and what they listen to (personal-hub's var/catalog/, mounted read-only)
    Catalog::class => static fn (Container $c): PlatformCatalog => new PlatformCatalog(
        $c->get(Environment::class)->variable('CATALOG_FILE') ?? '/catalog/services.json',
    ),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'journal',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'journal'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume on the hub). The tests keep none
    // (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings):
    // a run's span is a child of the span current when it starts (the request's, an event's
    // consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
