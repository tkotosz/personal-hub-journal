<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\CheckServices\CheckServices;
use App\Application\CheckServices\Data\CheckRequest;
use App\Domain\NoAnswer;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's look at the platform's alerts, once a minute. An answer that does not come is logged
 * when it stops coming and when it comes again, not every minute: Grafana may sleep for a while.
 */
final class AlertChecks
{
    private const int EVERY_SECONDS = 60;

    private ?int $lastAt = null;
    private ?string $trouble = null;

    public function __construct(private readonly Pipelines $pipelines, private readonly LoggerInterface $logger)
    {
    }

    /** @param int $now seconds of a clock that only goes forward */
    public function whenDue(int $now): void
    {
        if ($this->lastAt !== null && $now - $this->lastAt < self::EVERY_SECONDS) {
            return;
        }
        $this->lastAt = $now;
        $result = $this->pipelines->run(CheckServices::class, new CheckRequest());
        $trouble = match (true) {
            $result instanceof NoAnswer => $result->reason,
            $result instanceof BrokenPipe => $result->exception->getMessage(),
            default => null,
        };
        if ($trouble !== null && $trouble !== $this->trouble) {
            $this->logger->warning('How the services are is not known: {reason}', ['reason' => $trouble]);
        }
        if ($trouble === null && $this->trouble !== null) {
            $this->logger->info('The alerts answer again');
        }
        $this->trouble = $trouble;
    }
}
