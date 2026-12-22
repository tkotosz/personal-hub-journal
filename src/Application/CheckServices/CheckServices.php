<?php

declare(strict_types=1);

namespace App\Application\CheckServices;

use App\Application\CheckServices\Component\KeepProblems;
use App\Application\CheckServices\Component\ReadAlerts;
use App\Application\CheckServices\Data\Checked;
use App\Application\CheckServices\Data\CheckRequest;
use App\Domain\NoAnswer;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case the worker runs once a minute: the alerts read, and what is wrong kept. */
final readonly class CheckServices
{
    /** @return Pipeline<CheckRequest, Checked, NoAnswer|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CheckRequest::class, 'Check services')
            ->pipe(ReadAlerts::class)
            ->pipe(KeepProblems::class);
    }
}
