<?php

declare(strict_types=1);

namespace App\Application\PurgeEvents\Component;

use App\Application\PurgeEvents\Data\Purged;
use App\Application\PurgeEvents\Data\PurgeRequest;
use App\Domain\Journal;
use App\Domain\RoutineEvents;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The events recorded more than 30 days ago removed, and the routine ones that did not fail after a
 * day. The store can be down: that throws.
 */
final readonly class RemoveOldEvents
{
    public const string KEPT = '-30 days';
    public const string ROUTINE_KEPT = '-1 day';

    public function __construct(private Journal $journal, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(PurgeRequest $request): Purged
    {
        $now = $this->clock->now();

        return new Purged(
            $this->journal->removeRecordedBefore($now->modify(self::KEPT))
            + $this->journal->removeSuccessfulRecordedBefore(RoutineEvents::types(), $now->modify(self::ROUTINE_KEPT)),
        );
    }
}
