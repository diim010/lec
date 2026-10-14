<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Published for every on-hand movement and every reservation change, so storefront caches and
 * integrations can follow availability. `movement_id` is null for reservation changes.
 */
final class StockChanged extends DomainEvent
{
    public function __construct(
        public readonly int $stockItemId,
        public readonly int $warehouseId,
        public readonly int $variantId,
        public readonly string $sku,
        public readonly string $onHand,
        public readonly string $reserved,
        public readonly string $available,
        public readonly ?int $movementId,
        public readonly string $movementType,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'inventory.stock.changed';
    }

    public static function webhookAlias(): string
    {
        return 'stock.changed';
    }

    public function aggregateType(): string
    {
        return 'inventory.stock_item';
    }

    public function aggregateId(): int
    {
        return $this->stockItemId;
    }

    public function payload(): array
    {
        return [
            'warehouse_id' => $this->warehouseId,
            'variant_id' => $this->variantId,
            'sku' => $this->sku,
            'on_hand' => $this->onHand,
            'reserved' => $this->reserved,
            'available' => $this->available,
            'movement_id' => $this->movementId,
            'movement_type' => $this->movementType,
        ];
    }
}
