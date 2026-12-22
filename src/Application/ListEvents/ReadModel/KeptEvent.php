<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

use App\Domain\Event;

/** An event and its place in the order of arrival. */
final readonly class KeptEvent
{
    public function __construct(public int $position, public Event $event)
    {
    }
}
