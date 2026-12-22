<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

use App\Domain\Event;

/** An event as the list shows it: with its place and the services that listen to its type now. */
final readonly class ListedEvent
{
    /** @param list<string> $receivedBy */
    public function __construct(public int $position, public Event $event, public array $receivedBy)
    {
    }
}
