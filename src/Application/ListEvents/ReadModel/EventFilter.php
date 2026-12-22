<?php

declare(strict_types=1);

namespace App\Application\ListEvents\ReadModel;

use App\Domain\BindingPattern;
use App\Domain\Event;
use App\Domain\Outcome;

/** Which events to give: every condition set must hold; null leaves a condition out. */
final readonly class EventFilter
{
    /**
     * @param list<string>|null $sources sent by one of these services
     * @param list<BindingPattern>|null $types of a type one of these matches
     * @param list<BindingPattern> $exceptTypes of a type none of these matches
     * @param list<string>|null $actors done by one of these
     */
    public function __construct(
        public ?array $sources,
        public ?array $types,
        public array $exceptTypes,
        public ?string $subject,
        public ?string $traceId,
        public ?Outcome $outcome,
        public ?array $actors,
    ) {
    }

    public static function everything(): self
    {
        return new self(null, null, [], null, null, null, null);
    }

    public function letsThrough(Event $event): bool
    {
        return ($this->sources === null || in_array($event->source, $this->sources, true))
            && ($this->types === null || self::oneMatches($this->types, $event))
            && !self::oneMatches($this->exceptTypes, $event)
            && ($this->subject === null || $event->subject === $this->subject)
            && ($this->traceId === null || $event->traceId === $this->traceId)
            && ($this->outcome === null || $event->outcome === $this->outcome)
            && ($this->actors === null || in_array($event->actor, $this->actors, true));
    }

    /** @param list<BindingPattern> $patterns */
    private static function oneMatches(array $patterns, Event $event): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern->matches($event->type)) {
                return true;
            }
        }

        return false;
    }
}
