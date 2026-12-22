<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ListEvents\ReadModel\KeptEvent;
use App\Application\ListEvents\ReadModel\Order;
use App\Domain\BindingPattern;
use App\Domain\Journal;
use App\Domain\Service;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Tests\Support\FixedClock;
use App\Tests\Support\TestEvent;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: the services there are, the events that arrived, what the journal holds. */
final class EventsContext implements Context
{
    public function __construct(
        private readonly Journal $journal,
        private readonly JournalView $view,
        private readonly InMemoryCatalog $catalog,
        private readonly FixedClock $clock,
    ) {
    }

    #[Given(':service listens to :pattern')]
    public function listensTo(string $service, string $pattern): void
    {
        $read = BindingPattern::from($pattern);
        Assert::isInstanceOf($read, BindingPattern::class);
        $this->catalog->put(new Service($service, [$read]));
    }

    #[Given(':service does not listen to anything')]
    public function listensToNothing(string $service): void
    {
        $this->catalog->put(new Service($service, []));
    }

    #[Given(':service announced :type about :subject')]
    public function announced(string $service, string $type, string $subject): void
    {
        $this->journal->add(TestEvent::of($service, $type, $subject, $this->clock->now()));
    }

    #[Given('/^(\S+) announced "([^"]+)" about "([^"]+)" (\d+) (minutes|hours|days) ago$/')]
    public function announcedAgo(string $service, string $type, string $subject, int $count, string $unit): void
    {
        $at = $this->clock->now()->modify("-$count $unit");
        $this->journal->add(TestEvent::of($service, $type, $subject, $at));
    }

    #[Given(':service announced :type about :subject with the status :status :count hours ago')]
    public function announcedWithAStatus(
        string $service,
        string $type,
        string $subject,
        string $status,
        int $count,
    ): void {
        $at = $this->clock->now()->modify("-$count hours");
        $this->journal->add(TestEvent::of($service, $type, $subject, $at, status: $status));
    }

    #[Given(':service announced :type done by :actor')]
    public function announcedDoneBy(string $service, string $type, string $actor): void
    {
        $this->journal->add(TestEvent::of($service, $type, null, $this->clock->now(), actor: $actor));
    }

    #[Given(':service announced :type in the chain :chain')]
    public function announcedInAChain(string $service, string $type, string $chain): void
    {
        $this->journal->add(TestEvent::of($service, $type, null, $this->clock->now(), $chain));
    }

    #[Then('the journal holds :count event(s)')]
    public function holdsSoMany(int $count): void
    {
        Assert::same($this->view->count(EventFilter::everything()), $count);
    }

    #[Then('the journal holds :type from :service about :subject')]
    public function holds(string $type, string $service, string $subject): void
    {
        $kept = array_map(static fn (KeptEvent $kept): array => [
            $kept->event->type->asString(),
            $kept->event->source,
            $kept->event->subject,
        ], $this->view->find(EventFilter::everything(), Order::NewestFirst, null, 100));
        Assert::inArray([$type, $service, $subject], $kept);
    }
}
