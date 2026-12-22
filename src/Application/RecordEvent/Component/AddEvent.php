<?php

declare(strict_types=1);

namespace App\Application\RecordEvent\Component;

use App\Application\RecordEvent\Data\Recorded;
use App\Domain\Event;
use App\Domain\Journal;
use RuntimeException;

/** The event put into the journal. The store can be down: that throws. */
final readonly class AddEvent
{
    public function __construct(private Journal $journal)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(Event $event): Recorded
    {
        return new Recorded($this->journal->add($event));
    }
}
