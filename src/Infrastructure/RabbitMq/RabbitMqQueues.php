<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use App\Application\ShowQueues\ReadModel\Queue;
use App\Application\ShowQueues\ReadModel\QueuesView;
use App\Domain\NoAnswer;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match_all;

/**
 * The queues as RabbitMQ measures them, from its own Prometheus endpoint (the plugin
 * rabbitmq_prometheus, `/metrics/detailed`), which the platform's network reads without a password
 * and which holds numbers only, never a message.
 */
final readonly class RabbitMqQueues implements QueuesView
{
    private const string QUEUES = '/metrics/detailed?family=queue_coarse_metrics&family=queue_delivery_metrics';

    private const string WAITING = 'messages_ready';
    private const string IN_PROGRESS = 'messages_unacked';
    private const string HANDLED = 'messages_acked_total';

    /** @param string $url where RabbitMQ gives its metrics, such as `http://message-broker:15692` */
    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    public function read(): array|NoAnswer
    {
        try {
            $response = $this->http->request('GET', rtrim($this->url, '/') . self::QUEUES, [
                'max_redirects' => 0,
                'timeout' => 3,
                'max_duration' => 5,
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (ExceptionInterface) {
            return new NoAnswer('The message broker did not answer');
        }

        return $status === 200 ? self::queues($body) : new NoAnswer("The message broker answered $status");
    }

    /** @return list<Queue> */
    private static function queues(string $metrics): array
    {
        $names = implode('|', [self::WAITING, self::IN_PROGRESS, self::HANDLED]);
        preg_match_all(
            '/^rabbitmq_detailed_queue_(' . $names . ')\{(?:[^}]*,)?queue="([^"]+)"[^}]*\} (\S+)$/m',
            $metrics,
            $lines,
            PREG_SET_ORDER,
        );
        $counts = [];
        foreach ($lines as [, $metric, $queue, $count]) {
            $counts[$queue][$metric] = (int) (float) $count;
        }

        // a queue nothing was ever taken from has no number of handled ones
        return array_map(static fn (string $queue): Queue => new Queue(
            $queue,
            $counts[$queue][self::WAITING] ?? 0,
            $counts[$queue][self::IN_PROGRESS] ?? 0,
            $counts[$queue][self::HANDLED] ?? 0,
        ), array_values(array_unique(array_column($lines, 2))));
    }
}
