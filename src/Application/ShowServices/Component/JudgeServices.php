<?php

declare(strict_types=1);

namespace App\Application\ShowServices\Component;

use App\Application\ShowServices\ReadModel\ProblemsView;
use App\Application\ShowServices\ReadModel\ServiceState;
use App\Application\ShowServices\ReadModel\ServiceStates;
use App\Application\ShowServices\ReadModel\State;
use App\Application\ShowServices\ReadModel\StatesQuery;
use App\Domain\Catalog;
use App\Domain\KeptProblem;
use App\Domain\Level;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * Every running service judged by its problems, and anything else that has one (a part of the
 * platform, a service that is gone). Nothing is all right because nobody looked: once the alerts have
 * not answered for 10 minutes, or while a problem blinds the monitoring, a service is unknown. The
 * store or the catalog can't be read: that throws.
 */
final readonly class JudgeServices
{
    public const string TRUSTED = '-10 minutes';

    public function __construct(
        private ProblemsView $problems,
        private Catalog $catalog,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the store or the catalog can't be read */
    public function __invoke(StatesQuery $query): ServiceStates
    {
        $checkedAt = $this->problems->checkedAt();
        $services = [];
        foreach ($this->catalog->services() as $service) {
            $services[$service->name] = [];
        }
        $blinding = null;
        foreach ($this->problems->goingOn() as $kept) {
            $services[$kept->problem->service][] = $kept;
            $blinding ??= $kept->problem->blinds ? $kept : null;
        }
        ksort($services);
        $isTrusted = $checkedAt !== null && $checkedAt >= $this->clock->now()->modify(self::TRUSTED);
        $states = [];
        foreach ($services as $name => $problems) {
            $states[] = match (true) {
                !$isTrusted => new ServiceState($name, State::Unknown, $checkedAt, $problems),
                $blinding !== null && $blinding->problem->service !== $name
                    => new ServiceState($name, State::Unknown, $blinding->problem->since, $problems),
                default => self::judged($name, $problems),
            };
        }

        return new ServiceStates($checkedAt, $states);
    }

    /** @param list<KeptProblem> $problems the longest first */
    private static function judged(string $service, array $problems): ServiceState
    {
        foreach ([[Level::Failing, State::Failing], [Level::Attention, State::Attention]] as [$level, $state]) {
            $since = self::firstOf($problems, $level);
            if ($since !== null) {
                return new ServiceState($service, $state, $since, $problems);
            }
        }

        return new ServiceState($service, State::Ok, null, []);
    }

    /** @param list<KeptProblem> $problems the longest first */
    private static function firstOf(array $problems, Level $level): ?DateTimeImmutable
    {
        return array_find($problems, static fn (KeptProblem $kept): bool => $kept->problem->level === $level)
            ?->problem->since;
    }
}
