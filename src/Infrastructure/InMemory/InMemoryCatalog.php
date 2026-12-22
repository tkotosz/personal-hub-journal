<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Catalog;
use App\Domain\Service;

/** The running services in memory: for the application tests. */
final class InMemoryCatalog implements Catalog
{
    /** @var array<string, Service> by name */
    private array $services = [];

    public function put(Service $service): void
    {
        $this->services[$service->name] = $service;
        ksort($this->services);
    }

    public function services(): array
    {
        return array_values($this->services);
    }
}
