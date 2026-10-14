<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Events;

use Modules\Core\Domain\Events\DomainEvent;

/**
 * Published once when available stock crosses down to (or below) the reorder point, not on every change below it.
 */
final class StockLow extends DomainEvent
{
    public function __construct(
        public readonly int $stockItemId,
        public readonly int $warehouseId,
        public readonly int $variantId,
        public readonly string $sku,
        public readonly string $available,
        public readonly string $threshold,
    ) {
        parent::__construct();
    }

    public static function eventName(): string
    {
        return 'inventory.stock.low';
    }

    public static function webhookAlias(): string
    {
        return 'stock.low';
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
            'available' => $this->available,
            'threshold' => $this->threshold,
        ];
    }
}
