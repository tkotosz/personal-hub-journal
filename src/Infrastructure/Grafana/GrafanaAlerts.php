<?php

declare(strict_types=1);

namespace App\Infrastructure\Grafana;

use App\Domain\Alerts;
use App\Domain\Level;
use App\Domain\NoAnswer;
use App\Domain\Problem;
use App\Domain\Reading;
use DateMalformedStringException;
use PersonalHub\Sdk\Connections\Connections;
use PersonalHub\Sdk\Connections\ConnectionsUnavailable;
use PersonalHub\Sdk\Connections\NoCredential;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable;
use Safe\Exceptions\JsonException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;

/**
 * The alert rules of the platform's Grafana with what they say now, in one request (its own address
 * and read-only token, a connection of the owner's: public/connections.yaml). An alert says which
 * service it is about and how bad it is in its labels (personal-hub's infra/grafana/):
 * `service`, `severity` (`page` or `attention`) and `blinds` (`all`).
 *
 * An answer is trusted only when it can be: no rules at all (the token sees none), a rule that can't
 * be evaluated, and rules not evaluated for a while are all answers that did not come. Give it an
 * HTTP client without a logger: the token travels in a header.
 */
final readonly class GrafanaAlerts implements Alerts
{
    private const string PROVIDER = 'grafana';
    private const string RULES = '/api/prometheus/grafana/api/v1/rules';

    /** a rule not evaluated for this long, or for three of its intervals, stands still */
    private const int STANDS_STILL_SECONDS = 600;

    public function __construct(
        private HttpClientInterface $http,
        private Connections $connections,
        private ClockInterface $clock,
    ) {
    }

    public function read(): Reading|NoAnswer
    {
        try {
            $fields = $this->connections->credential(self::PROVIDER)->fields;
        } catch (NoCredential $exception) {
            return new NoAnswer("There is no Grafana connection to use ($exception->reason)");
        } catch (ConnectionsUnavailable) {
            return new NoAnswer('The connections service did not answer');
        }
        $url = rtrim(trim($fields['url'] ?? ''), '/');
        if (!str_starts_with($url, 'https://')) {
            return new NoAnswer('The Grafana connection\'s address does not start with https://');
        }
        try {
            $response = $this->http->request('GET', $url . self::RULES, [
                'auth_bearer' => trim($fields['token'] ?? ''),
                'max_redirects' => 0,
                'timeout' => 10,
                'max_duration' => 20,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface) {
            return new NoAnswer('Grafana did not answer');
        }
        if ($status === 401 || $status === 403) {
            $this->connections->forget(self::PROVIDER);

            return new NoAnswer("Grafana refused the token ($status)");
        }

        if ($status !== 200) {
            return new NoAnswer("Grafana answered $status");
        }
        try {
            return $this->reading(json_decode($body, true));
        } catch (JsonException) {
            return new NoAnswer('Grafana\'s answer is not JSON');
        }
    }

    private function reading(mixed $body): Reading|NoAnswer
    {
        $rules = 0;
        $problems = [];
        foreach (self::items(self::map($body, 'data'), 'groups') as $group) {
            $interval = is_int($group['interval'] ?? null) ? $group['interval'] : 0;
            foreach (self::items($group, 'rules') as $rule) {
                if (($rule['isPaused'] ?? false) === true) {
                    continue;
                }
                ++$rules;
                $title = self::text($rule, 'name');
                if (($rule['health'] ?? null) === 'error') {
                    return new NoAnswer("Grafana can't evaluate the rule \"$title\"");
                }
                if ($this->standsStill($rule, $interval)) {
                    return new NoAnswer("Grafana has not evaluated the rule \"$title\" for a while");
                }
                foreach (self::items($rule, 'alerts') as $alert) {
                    $problem = $this->problem($title, $alert);
                    if ($problem !== null) {
                        $key = "$problem->service $problem->title";
                        $problems[$key] = self::together($problems[$key] ?? null, $problem);
                    }
                }
            }
        }

        return $rules === 0
            ? new NoAnswer('Grafana gave no alert rules: can the token read them?')
            : new Reading(array_values($problems));
    }

    /** @param array<array-key, mixed> $rule */
    private function standsStill(array $rule, int $interval): bool
    {
        $evaluated = self::time($rule['lastEvaluation'] ?? null);
        $longest = max(self::STANDS_STILL_SECONDS, 3 * $interval);

        return $evaluated === null || $evaluated < $this->clock->now()->modify("-$longest seconds");
    }

    /**
     * The problem a firing alert tells of; null for one that doesn't fire. "Alerting (NoData)" fires,
     * and so does "Recovering"; "Normal", "Pending" and their kinds do not.
     *
     * @param array<array-key, mixed> $alert
     */
    private function problem(string $title, array $alert): ?Problem
    {
        $state = self::text($alert, 'state');
        if (!str_starts_with($state, 'Alerting') && !str_starts_with($state, 'Recovering')) {
            return null;
        }
        $labels = self::map($alert, 'labels');
        $annotations = self::map($alert, 'annotations');
        $service = self::text($labels, 'service');
        $detail = self::text($annotations, 'description');

        return new Problem(
            $service === '' ? 'platform' : $service,
            $title,
            self::text($labels, 'severity') === 'attention' ? Level::Attention : Level::Failing,
            $detail === '' ? self::text($annotations, 'summary') : $detail,
            1,
            self::time($alert['activeAt'] ?? null) ?? $this->clock->now(),
            self::text($labels, 'blinds') === 'all',
        );
    }

    /** One problem for the alerts of a rule about one service: the first one's start, the last one's words. */
    private static function together(?Problem $one, Problem $other): Problem
    {
        if ($one === null) {
            return $other;
        }

        return new Problem(
            $one->service,
            $one->title,
            $one->level === Level::Failing ? $one->level : $other->level,
            $other->since > $one->since ? $other->detail : $one->detail,
            $one->alerts + 1,
            min($one->since, $other->since),
            $one->blinds || $other->blinds,
        );
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        try {
            return is_string($value) && $value !== '' ? new DateTimeImmutable($value) : null;
        } catch (DateMalformedStringException) {
            return null;
        }
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $from, string $key): array
    {
        $value = is_array($from) ? ($from[$key] ?? null) : null;

        return is_array($value) ? $value : [];
    }

    /** @return list<array<array-key, mixed>> */
    private static function items(mixed $from, string $key): array
    {
        return array_values(array_filter(self::map($from, $key), is_array(...)));
    }

    /** @param array<array-key, mixed> $from */
    private static function text(array $from, string $key): string
    {
        $value = $from[$key] ?? null;

        return is_string($value) ? $value : '';
    }
}
