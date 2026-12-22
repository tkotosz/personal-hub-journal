<?php

declare(strict_types=1);

namespace App\Application\RecordEvent;

use App\Application\RecordEvent\Component\AddEvent;
use App\Application\RecordEvent\Component\ReadEvent;
use App\Application\RecordEvent\Data\ArrivedEvent;
use App\Application\RecordEvent\Data\Recorded;
use App\Domain\InvalidEvent;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case an event arriving runs: its metadata kept, once. */
final readonly class RecordEvent
{
    /** @return Pipeline<ArrivedEvent, Recorded, InvalidEvent|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ArrivedEvent::class, 'Record event')
            ->pipe(ReadEvent::class)
            ->pipe(AddEvent::class);
    }
}
