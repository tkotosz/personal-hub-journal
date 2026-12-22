<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The hub's running services. */
interface Catalog
{
    /**
     * @return list<Service> by name; none before the platform wrote its first catalog
     * @throws RuntimeException the catalog can't be read
     */
    public function services(): array;
}
