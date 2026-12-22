<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The events of the hub's everyday work: a rule that ran, a search document sent. They are most of
 * what arrives, and say nothing the sender does not keep itself, so the journal keeps them for a
 * day only (a failed one as long as any other).
 */
final readonly class RoutineEvents
{
    private const array TYPES = [
        'automations.run.finished',
        '*.searchDocument.*',
        '*.searchReindex.*',
        'search.reindex.requested',
    ];

    private function __construct()
    {
    }

    /** @return list<BindingPattern> */
    public static function types(): array
    {
        return array_values(array_filter(
            array_map(BindingPattern::from(...), self::TYPES),
            static fn (BindingPattern|InvalidPattern $type): bool => $type instanceof BindingPattern,
        ));
    }
}
