<?php

declare(strict_types=1);

namespace App\Application\ShowQueues\ReadModel;

use App\Domain\NoAnswer;

/** The message broker's queues. */
interface QueuesView
{
    /**
     * Never throws: whatever goes wrong is an answer that did not come.
     *
     * @return list<Queue>|NoAnswer
     */
    public function read(): array|NoAnswer;
}
