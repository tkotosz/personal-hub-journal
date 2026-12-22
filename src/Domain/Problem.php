<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** What is wrong with a service, as the alerts say: one for each alert, however often it fires. */
final readonly class Problem
{
    /**
     * @param string $service the service it is about, or a part of the platform (`proxy`, `backup`)
     * @param string $title the alert's name
     * @param string $detail what it means and what to look at
     * @param int $alerts how many times it fires at once (a run that broke fires for itself)
     * @param DateTimeImmutable $since when it began
     * @param bool $blinds whether nothing can be known about any other service while it lasts
     */
    public function __construct(
        public string $service,
        public string $title,
        public Level $level,
        public string $detail,
        public int $alerts,
        public DateTimeImmutable $since,
        public bool $blinds = false,
    ) {
    }

    public function isTheSameAs(self $other): bool
    {
        return $this->service === $other->service && $this->title === $other->title;
    }

    /** The problem as it is told now: it began when it began, and fired at most so often. */
    public function goesOnAs(self $told): self
    {
        return new self(
            $this->service,
            $this->title,
            $told->level,
            $told->detail,
            max($this->alerts, $told->alerts),
            $this->since,
            $told->blinds,
        );
    }
}
