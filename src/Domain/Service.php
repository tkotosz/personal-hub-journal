<?php

declare(strict_types=1);

namespace App\Domain;

/** A service of the hub and the events it listens to, as its labels say (contract/labels.md). */
final readonly class Service
{
    /** @param list<BindingPattern> $consumes */
    public function __construct(public string $name, public array $consumes)
    {
    }

    /**
     * Whether events of the type are for this service. A pattern that names nothing (`#`, `*.*.*`)
     * does not count: who listens to every event would be named on each, which says nothing.
     */
    public function receives(EventType $type): bool
    {
        foreach ($this->consumes as $pattern) {
            if ($pattern->namesSomething() && $pattern->matches($type)) {
                return true;
            }
        }

        return false;
    }
}
