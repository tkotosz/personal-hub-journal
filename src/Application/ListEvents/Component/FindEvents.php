<?php

declare(strict_types=1);

namespace App\Application\ListEvents\Component;

use App\Application\ListEvents\ReadModel\EventPage;
use App\Application\ListEvents\ReadModel\EventsQuery;
use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ListEvents\ReadModel\ListedEvent;
use App\Domain\Catalog;
use App\Domain\EventType;
use App\Domain\Service;
use RuntimeException;

/**
 * A page of events, each with the services listening to its type now. The store or the catalog
 * can't be read: that throws.
 */
final readonly class FindEvents
{
    public function __construct(private JournalView $journal, private Catalog $catalog)
    {
    }

    /** @throws RuntimeException the store or the catalog can't be read */
    public function __invoke(EventsQuery $query): EventPage
    {
        // one more than asked for, which says whether there is a next page
        $found = $this->journal->find($query->filter, $query->order, $query->after, $query->first + 1);
        $services = $this->catalog->services();
        $events = [];
        foreach (array_slice($found, 0, $query->first) as $kept) {
            $events[] = new ListedEvent(
                $kept->position,
                $kept->event,
                self::receivers($services, $kept->event->type),
            );
        }

        return new EventPage($events, count($found) > $query->first);
    }

    /**
     * @param list<Service> $services
     * @return list<string>
     */
    private static function receivers(array $services, EventType $type): array
    {
        $receivers = [];
        foreach ($services as $service) {
            if ($service->receives($type)) {
                $receivers[] = $service->name;
            }
        }

        return $receivers;
    }
}
