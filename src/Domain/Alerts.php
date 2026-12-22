<?php

declare(strict_types=1);

namespace App\Domain;

/** The platform's alerts, worked out by its monitoring. */
interface Alerts
{
    /** Never throws: whatever goes wrong is an answer that did not come. */
    public function read(): Reading|NoAnswer;
}
