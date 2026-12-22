<?php

declare(strict_types=1);

namespace App\Application\CountEvents\Component;

use App\Application\CountEvents\ReadModel\CountQuery;
use App\Application\CountEvents\ReadModel\EventCount;
use App\Application\ListEvents\ReadModel\JournalView;
use RuntimeException;

/** The events counted. The store can be down: that throws. */
final readonly class Count
{
    public function __construct(private JournalView $journal)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(CountQuery $query): EventCount
    {
        return new EventCount($this->journal->count($query->filter));
    }
}
