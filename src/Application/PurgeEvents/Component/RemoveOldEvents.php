<?php

declare(strict_types=1);

namespace App\Application\PurgeEvents\Component;

use App\Application\PurgeEvents\Data\Purged;
use App\Application\PurgeEvents\Data\PurgeRequest;
use App\Domain\Journal;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** The events recorded more than 30 days ago removed. The store can be down: that throws. */
final readonly class RemoveOldEvents
{
    public const string KEPT = '-30 days';

    public function __construct(private Journal $journal, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(PurgeRequest $request): Purged
    {
        return new Purged($this->journal->removeRecordedBefore($this->clock->now()->modify(self::KEPT)));
    }
}
