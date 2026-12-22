<?php

declare(strict_types=1);

namespace App\Application\CheckServices\Component;

use App\Application\CheckServices\Data\CheckRequest;
use App\Domain\Alerts;
use App\Domain\NoAnswer;
use App\Domain\Reading;

/** The alerts as they are now. */
final readonly class ReadAlerts
{
    public function __construct(private Alerts $alerts)
    {
    }

    public function __invoke(CheckRequest $request): Reading|NoAnswer
    {
        return $this->alerts->read();
    }
}
