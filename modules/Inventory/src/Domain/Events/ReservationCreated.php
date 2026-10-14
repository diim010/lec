<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

final class ReservationCreated extends DomainEvent
{
    /**
     * @param  list<array{line_id: int, warehouse_id: int, variant_id: int, quantity: string}>  $reservations
     */
    public function __construct(
        public readonly string $sourceType,
        public readonly int $sourceId,
        public readonly array $reservations,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'inventory.reservation.created';
    }

    public static function webhookAlias(): string
    {
        return 'stock.reserved';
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
        return ['source_type' => $this->sourceType, 'source_id' => $this->sourceId, 'reservations' => $this->reservations];
    }
}
