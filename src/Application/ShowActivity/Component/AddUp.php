<?php

declare(strict_types=1);

namespace App\Application\ShowActivity\Component;

use App\Application\ShowActivity\ReadModel\Activity;
use App\Application\ShowActivity\ReadModel\ActivityQuery;
use App\Application\ShowActivity\ReadModel\ActivityView;
use App\Application\ShowActivity\ReadModel\ServiceActivity;
use App\Application\ShowActivity\ReadModel\TypeActivity;
use App\Domain\Catalog;
use App\Domain\Service;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The events recorded in the last minutes added up per service: the ones it sent, and the ones of
 * the types it listens to. Every running service is there, a quiet one with zeros, and so is a
 * sender the catalog does not know (one stopped since). The store or the catalog can't be read:
 * that throws.
 */
final readonly class AddUp
{
    public function __construct(
        private ActivityView $activity,
        private Catalog $catalog,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the store or the catalog can't be read */
    public function __invoke(ActivityQuery $query): Activity
    {
        $since = $this->clock->now()->modify("-$query->minutes minutes");
        $types = $this->activity->since($since);
        $services = [];
        foreach ($this->catalog->services() as $service) {
            $services[$service->name] = $service;
        }
        foreach ($types as $type) {
            $services[$type->source] ??= new Service($type->source, []);
        }
        ksort($services);

        return new Activity($since, array_values(array_map(
            static fn (Service $service): ServiceActivity => self::of($service, $types),
            $services,
        )));
    }

    /** @param list<TypeActivity> $types */
    private static function of(Service $service, array $types): ServiceActivity
    {
        $sent = 0;
        $received = 0;
        $failed = 0;
        $last = null;
        foreach ($types as $type) {
            if ($type->source === $service->name) {
                $sent += $type->count;
                $failed += $type->failed;
                $last = self::later($last, $type->lastAt);
            }
            if ($service->receives($type->type)) {
                $received += $type->count;
            }
        }

        return new ServiceActivity($service->name, $sent, $received, $failed, $last);
    }

    private static function later(?DateTimeImmutable $one, DateTimeImmutable $other): DateTimeImmutable
    {
        return $one === null || $other > $one ? $other : $one;
    }
}
