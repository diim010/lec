<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Outbox;

use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Core\Domain\Events\DomainEvent;

/**
 * Transactional outbox (ADR-0007).
 */
final class Outbox
{
    public function record(DomainEvent $event): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Domain events must be recorded inside the transaction that changes state (transactional outbox).');
        }

        DB::table('core_outbox_messages')->insert([
            'message_id' => $event->messageId,
            'name' => $event::eventName(),
            'version' => $event::version(),
            'aggregate_type' => $event->aggregateType(),
            'aggregate_id' => $event->aggregateId(),
            'aggregate_ulid' => $event->aggregateUlid(),
            'payload' => json_encode([
                'id' => $event->messageId,
                'event' => $event::eventName(),
                'version' => $event::version(),
                'occurred_at' => $event->occurredAt->format(DATE_ATOM),
                'data' => $event->payload(),
            ], JSON_THROW_ON_ERROR),
            'occurred_at' => $event->occurredAt,
            'available_at' => now(),
        ]);

        // In-process listeners run after commit; webhooks go through the relay.
        DB::afterCommit(static function () use ($event): void {
            event($event);
            RelayOutbox::dispatch()->afterCommit();
        });
    }
}
