<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ListEvents\ReadModel\EventFilter;
use App\Application\ListEvents\ReadModel\JournalView;
use App\Application\ListEvents\ReadModel\Order;
use App\Application\RecordEvent\Data\ArrivedEvent;
use App\Application\RecordEvent\Data\Recorded;
use App\Application\RecordEvent\RecordEvent;
use App\Domain\InvalidEvent;
use App\Domain\Outcome;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RecordEvent use case (features/record_event.feature). */
final class RecordEventContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly JournalView $view,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When(':service announces :type about :subject')]
    public function announces(string $service, string $type, string $subject): void
    {
        $this->arrives(new ArrivedEvent('arrived-1', $service, $type, $subject, null, null, null, null, null));
    }

    #[When(':service announces :type done by :actor')]
    public function announcesDoneBy(string $service, string $type, string $actor): void
    {
        $this->arrives(new ArrivedEvent('arrived-1', $service, $type, null, null, null, null, null, $actor));
    }

    #[When(':service announces :type with the status :status')]
    public function announcesAStatus(string $service, string $type, string $status): void
    {
        $status = $status === '' ? null : $status;
        $this->arrives(new ArrivedEvent('arrived-1', $service, $type, null, null, $status, null, null, null));
    }

    #[When('the same event arrives again')]
    public function arrivesAgain(): void
    {
        $kept = $this->view->find(EventFilter::everything(), Order::NewestFirst, null, 1)[0]->event;
        $this->arrives(new ArrivedEvent(
            $kept->id,
            $kept->source,
            $kept->type->asString(),
            $kept->subject,
            $kept->time,
            null,
            null,
            null,
            null,
        ));
    }

    #[Then('the event is new')]
    public function isNew(): void
    {
        Assert::eq($this->lastResult->value, new Recorded(true));
    }

    #[Then('the event was there already')]
    public function wasThere(): void
    {
        Assert::eq($this->lastResult->value, new Recorded(false));
    }

    #[Then('the event is refused')]
    public function refused(): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidEvent::class);
    }

    #[Then('/^the event is kept as (a failure|no failure)$/')]
    public function keptAs(string $outcome): void
    {
        $kept = $this->view->find(EventFilter::everything(), Order::NewestFirst, null, 1);
        Assert::count($kept, 1);
        Assert::same($kept[0]->event->outcome, $outcome === 'a failure' ? Outcome::Failed : Outcome::Ok);
    }

    private function arrives(ArrivedEvent $event): void
    {
        $this->lastResult->value = $this->pipelines->run(RecordEvent::class, $event);
    }
}
