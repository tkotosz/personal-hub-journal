<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ListEvents\ReadModel\KeptEvent;
use App\Application\ListEvents\ReadModel\Order;
use App\Application\ShowActivity\ReadModel\ActivityView;
use App\Application\ShowActivity\ReadModel\TypeActivity;
use App\Domain\BindingPattern;
use App\Domain\Event;
use App\Domain\Journal;
use App\Domain\Outcome;
use DateTimeImmutable;

/** The journal in memory: for the application tests. */
final class InMemoryJournal implements Journal, JournalView, ActivityView
{
    /** @var array<int, Event> by position, oldest first */
    private array $events = [];

    private int $last = 0;

    public function add(Event $event): bool
    {
        foreach ($this->events as $kept) {
            if ($kept->source === $event->source && $kept->id === $event->id) {
                return false;
            }
        }
        $this->events[++$this->last] = $event;

        return true;
    }

    public function removeRecordedBefore(DateTimeImmutable $time): int
    {
        $before = count($this->events);
        $this->events = array_filter($this->events, static fn (Event $event): bool => $event->recordedAt >= $time);

        return $before - count($this->events);
    }

    public function removeSuccessfulRecordedBefore(array $types, DateTimeImmutable $time): int
    {
        $before = count($this->events);
        $this->events = array_filter($this->events, static fn (Event $event): bool => $event->recordedAt >= $time
            || $event->outcome === Outcome::Failed
            || !array_any($types, static fn (BindingPattern $type): bool => $type->matches($event->type)));

        return $before - count($this->events);
    }

    public function find(EventFilter $filter, Order $order, ?int $after, int $most): array
    {
        $found = [];
        foreach ($order === Order::NewestFirst ? array_reverse($this->events, true) : $this->events as $at => $event) {
            $isAfter = $after === null || ($order === Order::NewestFirst ? $at < $after : $at > $after);
            if ($isAfter && $filter->letsThrough($event)) {
                $found[] = new KeptEvent($at, $event);
            }
        }

        return array_slice($found, 0, $most);
    }

    public function count(EventFilter $filter): int
    {
        return count(array_filter($this->events, $filter->letsThrough(...)));
    }

    public function since(DateTimeImmutable $time): array
    {
        $types = [];
        foreach ($this->events as $event) {
            if ($event->recordedAt < $time) {
                continue;
            }
            $key = $event->source . ' ' . $event->type->asString();
            $known = $types[$key] ?? new TypeActivity($event->source, $event->type, 0, 0, $event->recordedAt);
            $types[$key] = new TypeActivity(
                $event->source,
                $event->type,
                $known->count + 1,
                $known->failed + ($event->outcome === Outcome::Failed ? 1 : 0),
                max($known->lastAt, $event->recordedAt),
            );
        }
        ksort($types);

        return array_values($types);
    }
}
