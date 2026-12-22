<?php

declare(strict_types=1);

namespace App\Application\CheckServices\Data;

/** The alerts were read, and so many problems go on. */
final readonly class Checked
{
    public function __construct(public int $problems)
    {
    }
}
