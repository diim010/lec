<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Events;

use Modules\Core\Infrastructure\Outbox\Outbox;

/**
 * Aggregate roots record events while mutating state. releaseEvents() must be called
 * inside the use-case transaction: events are persisted to the outbox atomically
 * with the state change and dispatched to in-process listeners only after commit.
 */
trait RecordsDomainEvents
{
    /** @var list<DomainEvent> */
    private array $recordedEvents = [];

    protected function recordEvent(DomainEvent $event): void
    {
        $this->recordedEvents[] = $event;
    }

    public function releaseEvents(): void
    {
        $events = $this->recordedEvents;
        $this->recordedEvents = [];

        foreach ($events as $event) {
            app(Outbox::class)->record($event);
        }
    }

    /**
     * @return list<DomainEvent>
     */
    public function pendingEvents(): array
    {
        return $this->recordedEvents;
    }
}
