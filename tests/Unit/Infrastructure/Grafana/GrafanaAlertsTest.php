<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Grafana;

use App\Domain\Level;
use App\Domain\NoAnswer;
use App\Domain\Problem;
use App\Domain\Reading;
use App\Infrastructure\Grafana\GrafanaAlerts;
use App\Tests\Support\FixedClock;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Grafana's answer (as its rules API gives it, 2026-12-22) made into problems, or into no answer. */
final class GrafanaAlertsTest extends TestCase
{
    private const string CREDENTIAL = '{"kind": "fields", "fields": {"url": "https://example.grafana.net/", '
        . '"token": "t0ken"}}';

    public function testTheFiringAlertsAreTheProblemsOneForAServiceAndARule(): void
    {
        $grafana = new MockResponse(self::rules([
            self::rule('Something broke', [
                self::alert('Alerting', ['service' => 'sync', 'severity' => 'page'], '07:50', 'Run 1'),
                self::alert('Alerting', ['service' => 'sync', 'severity' => 'page'], '07:55', 'Run 2'),
                self::alert('Recovering', ['service' => 'mail', 'severity' => 'page'], '07:40', 'Run 3'),
                self::alert('Normal (NoData)', ['service' => 'bills', 'severity' => 'page'], '07:30', 'Run 4'),
                self::alert('Pending', ['service' => 'files', 'severity' => 'page'], '07:59', 'Run 5'),
            ]),
            self::rule('Connection failing', [
                self::alert('Alerting', ['service' => 'mail', 'severity' => 'attention'], '07:00', 'Reconnect it'),
            ]),
            self::rule('No measurements', [
                self::alert('Alerting (NoData)', ['service' => 'collector', 'blinds' => 'all'], '07:58', ''),
            ]),
            self::rule('Of no service', [self::alert('Alerting', [], '07:59', 'Look')]),
        ]));

        $reading = self::alerts([new MockResponse(self::CREDENTIAL), $grafana])->read();

        self::assertEquals(new Reading([
            new Problem('sync', 'Something broke', Level::Failing, 'Run 2', 2, self::at('07:50')),
            new Problem('mail', 'Something broke', Level::Failing, 'Run 3', 1, self::at('07:40')),
            new Problem('mail', 'Connection failing', Level::Attention, 'Reconnect it', 1, self::at('07:00')),
            new Problem('collector', 'No measurements', Level::Failing, 'In short', 1, self::at('07:58'), true),
            new Problem('platform', 'Of no service', Level::Failing, 'Look', 1, self::at('07:59')),
        ]), $reading);
        self::assertSame(
            'https://example.grafana.net/api/prometheus/grafana/api/v1/rules',
            $grafana->getRequestUrl(),
        );
        $headers = $grafana->getRequestOptions()['headers'] ?? null;
        self::assertIsArray($headers);
        self::assertContains('Authorization: Bearer t0ken', $headers);
    }

    public function testNothingFiringIsAnAnswer(): void
    {
        $body = self::rules([self::rule('Something broke', []), ['name' => 'Paused', 'isPaused' => true]]);

        $reading = self::alerts([new MockResponse(self::CREDENTIAL), new MockResponse($body)])->read();

        self::assertEquals(new Reading([]), $reading);
    }

    #[DataProvider('untrusted')]
    public function testAnAnswerThatCannotBeTrustedIsNone(MockResponse $grafana, string $reason): void
    {
        $answer = self::alerts([new MockResponse(self::CREDENTIAL), $grafana])->read();

        self::assertEquals(new NoAnswer($reason), $answer);
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function untrusted(): iterable
    {
        yield 'asleep' => [new MockResponse('Loading', ['http_code' => 503]), 'Grafana answered 503'];
        yield 'the token refused' => [
            new MockResponse('{}', ['http_code' => 401]),
            'Grafana refused the token (401)',
        ];
        yield 'no connection' => [
            new MockResponse([new TransportException('no route')]),
            'Grafana did not answer',
        ];
        $none = 'Grafana gave no alert rules: can the token read them?';
        yield 'no rules' => [new MockResponse(self::rules([])), $none];
        yield 'no JSON' => [new MockResponse('<html>'), 'Grafana\'s answer is not JSON'];
        yield 'a rule in error' => [
            new MockResponse(self::rules([['health' => 'error', ...self::rule('Backup missing', [])]])),
            'Grafana can\'t evaluate the rule "Backup missing"',
        ];
        $still = 'Grafana has not evaluated the rule "Backup missing" for a while';
        yield 'a rule that stands still' => [
            new MockResponse(self::rules([['lastEvaluation' => '2026-12-14T07:44:59Z', 'name' => 'Backup missing']])),
            $still,
        ];
        yield 'a rule never evaluated' => [
            new MockResponse(self::rules([['lastEvaluation' => '0001-01-01T00:00:00Z', 'name' => 'Backup missing']])),
            $still,
        ];
    }

    #[DataProvider('unconnected')]
    public function testWithoutAConnectionThereIsNoAnswer(MockResponse $connections, string $reason): void
    {
        self::assertEquals(new NoAnswer($reason), self::alerts([$connections])->read());
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function unconnected(): iterable
    {
        yield 'not granted' => [
            new MockResponse('{"error": "not_granted"}', ['http_code' => 409]),
            'There is no Grafana connection to use (not_granted)',
        ];
        yield 'connections down' => [
            new MockResponse('{}', ['http_code' => 500]),
            'The connections service did not answer',
        ];
        yield 'an address that is not secret in transit' => [
            new MockResponse('{"kind": "fields", "fields": {"url": "http://example.net", "token": "t0ken"}}'),
            'The Grafana connection\'s address does not start with https://',
        ];
    }

    /** @param list<MockResponse> $responses */
    private static function alerts(array $responses): GrafanaAlerts
    {
        $http = new MockHttpClient($responses);
        $clock = new FixedClock();

        return new GrafanaAlerts($http, new Connections($http, 'journal.token', $clock), $clock);
    }

    /** @param list<array<string, mixed>> $rules */
    private static function rules(array $rules): string
    {
        $group = ['name' => 'platform', 'interval' => 300, 'rules' => $rules];

        return json_encode(['status' => 'success', 'data' => ['groups' => [$group]]], JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $alerts
     * @return array<string, mixed>
     */
    private static function rule(string $name, array $alerts): array
    {
        return ['name' => $name, 'lastEvaluation' => '2026-12-14T07:59:00Z', 'alerts' => $alerts];
    }

    /**
     * @param array<string, string> $labels
     * @return array<string, mixed>
     */
    private static function alert(string $state, array $labels, string $time, string $description): array
    {
        return [
            'state' => $state,
            'labels' => $labels,
            'annotations' => ['summary' => 'In short', 'description' => $description],
            'activeAt' => "2026-12-14T$time:00Z",
        ];
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-14T$time:00Z");
    }
}
