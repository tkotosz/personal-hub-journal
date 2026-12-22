<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Journal;
use App\Domain\Service;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Tests\Support\TestEvent;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and an event kept
 * read back through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $none = (string) $kernel->handle(Requests::get('/metrics'))->getBody();
        $kernel->container()->get(Journal::class)->add(
            TestEvent::of('files', 'files.file.created', 'f1', new DateTimeImmutable('2026-12-14T08:00:00Z')),
        );
        $kernel->container()->get(InMemoryCatalog::class)->put(new Service('files', []));
        $one = (string) $kernel->handle(Requests::get('/metrics'))->getBody();

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
        self::assertStringContainsString("journal_last_position 0\n", $none);
        self::assertStringContainsString("journal_last_position 1\n", $one);
        self::assertStringContainsString("journal_last_recorded_timestamp_seconds 1797235200\n", $one);
        self::assertStringContainsString("journal_alerts_checked_timestamp_seconds 0\n", $one);
        self::assertStringContainsString("journal_expected_service{service=\"files\"} 1\n", $one);
    }

    public function testAnEventKeptIsListedAndCounted(): void
    {
        $kernel = TestContainer::kernel();
        $kernel->container()->get(Journal::class)->add(
            TestEvent::of('files', 'files.file.created', 'f1', new DateTimeImmutable('2026-12-14T08:00:00Z')),
        );

        $answer = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ journalEvents { nodes { type subject } totalCount } }',
        ]));

        self::assertSame(['data' => ['journalEvents' => [
            'nodes' => [['type' => 'files.file.created', 'subject' => 'f1']],
            'totalCount' => 1,
        ]]], Responses::json($answer));
    }
}
