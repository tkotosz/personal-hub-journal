<?php

declare(strict_types=1);

namespace App\Application\ShowQueues\ReadModel;

/** A queue of the message broker, as the broker counts it. */
final readonly class Queue
{
    /**
     * @param int $waiting the messages nobody took yet
     * @param int $inProgress the messages taken and not finished yet
     * @param int $handled the messages finished since the broker started
     */
    public function __construct(public string $name, public int $waiting, public int $inProgress, public int $handled)
    {
    }
}
