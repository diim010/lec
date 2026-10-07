<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Events;

use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Base for domain/integration events (ADR-0007). Events are the only asynchronous
 * channel between modules; payloads carry ids and snapshots, never foreign models.
 * Every recorded event is written to core_outbox_messages in the same transaction
 * as the state change, then relayed to listeners and webhooks.
 */
abstract class DomainEvent
{
    public readonly string $messageId;

    public readonly DateTimeImmutable $occurredAt;

    public function __construct()
    {
        $this->messageId = (string) Str::ulid();
        $this->occurredAt = new DateTimeImmutable;
    }

    /**
     * Stable public name, "<module>.<aggregate>.<verb>", e.g. "sales.order.placed".
     */
    abstract public static function eventName(): string;

    /**
     * Aggregate type, e.g. "sales.order".
     */
    abstract public function aggregateType(): string;

    abstract public function aggregateId(): int;

    public function aggregateUlid(): ?string
    {
        return null;
    }

    public static function version(): int
    {
        return 1;
    }

    /**
     * Public alias used for webhooks ("order.placed"); null keeps the event internal.
     */
    public static function webhookAlias(): ?string
    {
        return null;
    }

    /**
     * Serializable payload for webhooks / outbox (public ids only).
     *
     * @return array<string, mixed>
     */
    abstract public function payload(): array;
}
