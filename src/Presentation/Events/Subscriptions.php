<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the service listens to: its queue on the `events` exchange (named after the service;
 * the platform lets its broker user use only `journal` and `journal.*`) and the routing key
 * pattern bound to it: every event there is. `db:migrate` declares them; the worker consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'journal';

    /** @var list<string> */
    public const array PATTERNS = ['#'];
}
