<?php

declare(strict_types=1);

namespace App\Domain;

/** A service of the hub and the events it listens to, as its labels say (contract/labels.md). */
final readonly class Service
{
    private const string JOURNAL = 'journal';

    /** @param list<BindingPattern> $consumes */
    public function __construct(public string $name, public array $consumes)
    {
    }

    /**
     * Whether events of the type are for this service. None is for the journal itself: it takes in
     * every event only to remember it, and naming it on each would say nothing.
     */
    public function receives(EventType $type): bool
    {
        if ($this->name === self::JOURNAL) {
            return false;
        }
        foreach ($this->consumes as $pattern) {
            if ($pattern->matches($type)) {
                return true;
            }
        }

        return false;
    }
}
