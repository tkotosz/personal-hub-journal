<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform;

use App\Domain\BindingPattern;
use App\Domain\Catalog;
use App\Domain\Service;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\JsonException;

use function Safe\file_get_contents;
use function Safe\json_decode;

/**
 * The running services as personal-hub's bin/compose-schema lists them (`services.json`: each with
 * its name and its labels, `consumes` a comma-separated list), read afresh each time: the platform
 * replaces the file when a service is deployed. An item that is no service or no pattern is left
 * out: the platform's own checks report it (contract/labels.md).
 */
final readonly class PlatformCatalog implements Catalog
{
    public function __construct(private string $file)
    {
    }

    public function services(): array
    {
        // written by the platform's first bin/compose-schema, which may run after this service starts
        if (!is_file($this->file)) {
            return [];
        }
        try {
            $listed = json_decode(file_get_contents($this->file), true);
        } catch (FilesystemException | JsonException $exception) {
            throw new RuntimeException(
                'The catalog of services can\'t be read: ' . $exception->getMessage(),
                0,
                $exception,
            );
        }
        $services = [];
        foreach (is_array($listed) ? $listed : [] as $item) {
            $name = is_array($item) ? ($item['name'] ?? null) : null;
            if (is_array($item) && is_string($name) && $name !== '') {
                $services[$name] = new Service($name, self::patterns($item['consumes'] ?? null));
            }
        }
        ksort($services);

        return array_values($services);
    }

    /** @return list<BindingPattern> */
    private static function patterns(mixed $label): array
    {
        $patterns = [];
        foreach (is_string($label) ? explode(',', $label) : [] as $item) {
            $pattern = BindingPattern::from(trim($item));
            if ($pattern instanceof BindingPattern) {
                $patterns[] = $pattern;
            }
        }

        return $patterns;
    }
}
