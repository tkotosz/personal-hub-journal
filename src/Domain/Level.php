<?php

declare(strict_types=1);

namespace App\Domain;

/** How bad a problem is: the service fails, or it works and something needs the owner. */
enum Level: string
{
    case Failing = 'FAILING';
    case Attention = 'ATTENTION';
}
