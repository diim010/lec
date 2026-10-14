<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Modules\Core\Domain\Context\CommerceContext;
use Modules\Inventory\Application\Data\FulfilmentCheck;
use Modules\Inventory\Application\Data\StockAvailabilityData;
use Modules\Inventory\Application\Data\StockShortage;
use Modules\Inventory\Application\Data\WarehouseStockData;
use Modules\Inventory\Domain\Contracts\StockAvailability;
use Modules\Inventory\Domain\Contracts\WarehouseDirectory;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\ValueObjects\Quantity;

/**
 * Sellable stock = on_hand - reserved over the warehouses the channel may use. Read-only, no locks:
 * the authoritative check is the reservation itself.
 */
final class EloquentStockAvailability implements StockAvailability
{
    public function __construct(private readonly WarehouseDirectory $warehouses) {}

    public function forVariant(int $variantId, CommerceContext $context): StockAvailabilityData
    {
        return $this->forVariants([$variantId], $context)[$variantId];
    }

    public function forVariants(array $variantIds, CommerceContext $context): array
    {
        $variantIds = array_values(array_unique($variantIds));
        $warehouses = [];
        foreach ($this->warehouses->forChannel($context->channelId) as $warehouse) {
            $warehouses[$warehouse->id] = $warehouse->code;
        }

        $perVariant = array_fill_keys($variantIds, []);

        if ($variantIds !== [] && $warehouses !== []) {
            $items = StockItem::query()
                ->whereIn('variant_id', $variantIds)
                ->whereIn('warehouse_id', array_keys($warehouses))
                ->get(['id', 'warehouse_id', 'variant_id', 'on_hand', 'reserved', 'available', 'backorder_policy', 'low_stock_threshold']);

            // Channel priority order, same as the allocator uses.
            $order = array_flip(array_keys($warehouses));
            foreach ($items->sortBy(fn (StockItem $item): int => $order[$item->warehouse_id]) as $item) {
                $perVariant[$item->variant_id][] = new WarehouseStockData(
                    $item->warehouse_id,
                    $warehouses[$item->warehouse_id],
                    (string) $item->on_hand,
                    (string) $item->reserved,
                    (string) $item->available,
                    $item->allowsBackorder(),
                    $item->low_stock_threshold === null ? null : (string) $item->low_stock_threshold,
                );
            }
        }

        $result = [];
        foreach ($perVariant as $variantId => $rows) {
            $available = $onHand = $reserved = '0.0000';
            $backorderable = false;

            foreach ($rows as $row) {
                $available = Quantity::add($available, Quantity::max('0', $row->available));
                $onHand = Quantity::add($onHand, $row->onHand);
                $reserved = Quantity::add($reserved, $row->reserved);
                $backorderable = $backorderable || $row->backorderable;
            }

            $result[$variantId] = new StockAvailabilityData($variantId, $available, $onHand, $reserved, $backorderable, $rows);
        }

        return $result;
    }

    public function canFulfil(array $quantities, CommerceContext $context): FulfilmentCheck
    {
        $availability = $this->forVariants(array_map('intval', array_keys($quantities)), $context);
        $shortages = [];

        foreach ($quantities as $variantId => $quantity) {
            $requested = Quantity::positive($quantity);
            $stock = $availability[(int) $variantId];

            if (! $stock->backorderable && Quantity::compare($stock->available, $requested) < 0) {
                $shortages[] = new StockShortage(null, (int) $variantId, $requested, $stock->available);
            }
        }

        return new FulfilmentCheck($shortages === [], $shortages);
    }
}
