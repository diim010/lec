<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Not enough stock for the document (backorders denied). Sales holds the order with `insufficient_stock`.
 */
final class ReservationFailed extends DomainEvent
{
    /**
     * @param  list<array{line_id: int|null, variant_id: int, requested: string, available: string}>  $shortages
     */
    public function __construct(
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly array $shortages,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'inventory.reservation.failed';
    }

    public static function webhookAlias(): string
    {
        return 'stock.insufficient';
    }

    public function aggregateType(): string
    {
        return 'inventory.reservation';
    }

    public function aggregateId(): int
    {
        return $this->sourceId;
    }

    public function payload(): array
    {
        return ['source_type' => $this->sourceType, 'source_id' => $this->sourceId, 'shortages' => $this->shortages];
    }
}
