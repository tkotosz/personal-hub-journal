<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\PurgeEvents\Data\Purged;
use App\Application\PurgeEvents\Data\PurgeRequest;
use App\Application\PurgeEvents\PurgeEvents;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Closure;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use PDOException;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

use function Safe\hrtime;

/**
 * The worker's rounds, until asked to stop: the events waiting on the service's queue recorded. A
 * round asks the database first and is skipped while it does not answer, so a database restarting
 * keeps no failed run. A round that fails is logged and the next one tries again. After each round
 * it reports, so a stop (Ctrl+C, SIGTERM from `docker stop`) ends it between rounds. Its scheduled
 * jobs: once a minute the platform's alerts read (AlertChecks); once a day and at the start, old events
 * removed.
 */
final readonly class Work
{
    /** at most this many events a round, so a stop never waits long */
    private const int EVENTS_A_ROUND = 500;

    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private Pipelines $pipelines,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        $failed = new FailedRounds();
        $purgedOn = null;
        $alerts = new AlertChecks($this->pipelines, $this->logger);
        for ($round = 1;; ++$round) {
            $handled = $this->onRootContext(fn (): ?int => $this->round($consumer));
            if ($handled === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($handled !== null) {
                $failed->none();
                $today = gmdate('Y-m-d');
                if ($purgedOn !== $today && $this->onRootContext($this->purge(...))) {
                    $purgedOn = $today;
                }
                $this->onRootContext(static fn () => $alerts->whenDue(hrtime()[0]));
            }
            if ($input->once || (yield from Ask::for(new Round($round, $handled ?? 0))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($handled === null || $handled === 0) {
                sleep($input->pause);
            }
        }
    }

    /**
     * Work on the root context (a round, a scheduled job): its spans start traces of their own, and
     * its log lines name no trace. The worker's run has a span too (the container's Observer), open
     * as long as the worker runs: work inside it would make the worker's whole life one trace.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function onRootContext(Closure $work): mixed
    {
        $scope = Context::getRoot()->activate();
        try {
            return $work();
        } finally {
            $scope->detach();
        }
    }

    /** Whether today's purge ran (a failure is logged, and tried again next round). */
    private function purge(): bool
    {
        $purged = $this->pipelines->run(PurgeEvents::class, new PurgeRequest());
        if (!$purged instanceof Purged) {
            $this->logger->error(
                'Removing old events failed: {message}',
                ['message' => $purged->exception->getMessage()],
            );

            return false;
        }
        $this->logger->info('Old events removed', ['count' => $purged->count]);

        return true;
    }

    /** @return int|null how many events it recorded; null when the round failed or was skipped */
    private function round(AmqpConsumer $consumer): ?int
    {
        try {
            $this->pdo->query('SELECT 1');
        } catch (PDOException $exception) {
            $this->logger->warning(
                'Database unreachable, round skipped: {message}',
                ['message' => $exception->getMessage()],
            );

            return null;
        }
        try {
            $handled = $consumer->receive($this->handle, self::EVENTS_A_ROUND);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }

        return $handled;
    }
}
