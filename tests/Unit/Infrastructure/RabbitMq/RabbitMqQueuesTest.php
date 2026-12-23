<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\RabbitMq;

use App\Application\ShowQueues\ReadModel\Queue;
use App\Domain\NoAnswer;
use App\Infrastructure\RabbitMq\RabbitMqQueues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** RabbitMQ's metrics (as its Prometheus endpoint gives them, 2026-12-23) made into queues. */
final class RabbitMqQueuesTest extends TestCase
{
    private const string METRICS = <<<'METRICS'
        # TYPE rabbitmq_detailed_queue_messages_ready gauge
        # HELP rabbitmq_detailed_queue_messages_ready Messages ready to be delivered to consumers
        rabbitmq_detailed_queue_messages_ready{vhost="/",queue="mail"} 4
        rabbitmq_detailed_queue_messages_ready{vhost="/",queue="search"} 1.2e+03
        # TYPE rabbitmq_detailed_queue_messages_unacked gauge
        rabbitmq_detailed_queue_messages_unacked{vhost="/",queue="mail"} 0
        rabbitmq_detailed_queue_messages_unacked{vhost="/",queue="search"} 25
        # TYPE rabbitmq_detailed_queue_messages gauge
        rabbitmq_detailed_queue_messages{vhost="/",queue="search"} 1225
        # TYPE rabbitmq_detailed_queue_messages_acked_total counter
        rabbitmq_detailed_queue_messages_acked_total{vhost="/",queue="search"} 90210
        rabbitmq_identity_info{rabbitmq_node="rabbit@broker",rabbitmq_cluster="rabbit@broker"} 1

        METRICS;

    public function testEachQueueHasItsNumbers(): void
    {
        $response = new MockResponse(self::METRICS);

        self::assertEquals(
            [new Queue('mail', 4, 0, 0), new Queue('search', 1200, 25, 90210)],
            self::queues($response)->read(),
        );
        self::assertSame(
            'http://broker:15692/metrics/detailed?family=queue_coarse_metrics&family=queue_delivery_metrics',
            $response->getRequestUrl(),
        );
    }

    public function testABrokerWithoutQueuesHasNone(): void
    {
        self::assertSame([], self::queues(new MockResponse(''))->read());
    }

    #[DataProvider('silences')]
    public function testAnythingElseIsNoAnswer(MockResponse $response, string $reason): void
    {
        self::assertEquals(new NoAnswer($reason), self::queues($response)->read());
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function silences(): iterable
    {
        yield 'an error' => [new MockResponse('', ['http_code' => 503]), 'The message broker answered 503'];
        yield 'nobody there' => [
            new MockResponse([new TransportException('no route')]),
            'The message broker did not answer',
        ];
    }

    private static function queues(MockResponse $response): RabbitMqQueues
    {
        return new RabbitMqQueues(new MockHttpClient($response), 'http://broker:15692/');
    }
}
