<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Row-lock helpers. Every write to a stock item happens on a row obtained here (SELECT ... FOR UPDATE,
 * ascending id so concurrent multi-row operations cannot deadlock) inside the caller's transaction.
 */
final class StockItemLocks
{
    public function __construct(private readonly ProductCatalog $catalog) {}

    /**
     * Serialises everything that happens to one business document (reserve, release, consume, expire).
     */
    public function lockSource(string $sourceType, int $sourceId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["{$sourceType}:{$sourceId}"]);
    }

    /**
     * @param  list<array{0: int, 1: int}>  $pairs  [warehouse id, variant id]
     * @return Collection<string, StockItem> locked, keyed by "warehouse:variant"
     */
    public function lockPairs(array $pairs): Collection
    {
        if ($pairs === []) {
            return new Collection;
        }

        return StockItem::query()
            ->where(function (Builder $query) use ($pairs): void {
                foreach ($pairs as [$warehouseId, $variantId]) {
                    $query->orWhere(fn (Builder $q) => $q->where('warehouse_id', $warehouseId)->where('variant_id', $variantId));
                }
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (StockItem $item): string => "{$item->warehouse_id}:{$item->variant_id}");
    }

    public function lockExisting(int $warehouseId, int $variantId): ?StockItem
    {
        return $this->lockPairs([[$warehouseId, $variantId]])->first();
    }

    /**
     * Locks the stock item, creating the (empty) row first when the variant has never been in the warehouse.
     */
    public function lockOrCreate(int $warehouseId, int $variantId): StockItem
    {
        if (($item = $this->lockExisting($warehouseId, $variantId)) !== null) {
            return $item;
        }

        $this->ensureExists($warehouseId, $variantId);

        return $this->lockExisting($warehouseId, $variantId)
            ?? throw new InventoryRuleViolation(__('inventory::errors.unknown_variant'), 'unknown_variant');
    }

    /**
     * Creates the empty stock row without locking it (callers that need several rows lock them together in id order).
     */
    public function ensureExists(int $warehouseId, int $variantId): void
    {
        if (StockItem::query()->where('warehouse_id', $warehouseId)->where('variant_id', $variantId)->exists()) {
            return;
        }

        $variant = $this->catalog->findVariant($variantId)
            ?? throw new InventoryRuleViolation(__('inventory::errors.unknown_variant'), 'unknown_variant');

        // A concurrent first receipt may insert the same row: insertOrIgnore keeps whichever won.
        DB::table('inv_stock_items')->insertOrIgnore([
            'public_id' => (string) Str::ulid(),
            'warehouse_id' => $warehouseId,
            'variant_id' => $variantId,
            'sku' => $variant->sku,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<int>  $variantIds
     * @param  list<int>  $warehouseIds
     * @return Collection<int, StockItem> locked, ascending id
     */
    public function lockForVariants(array $variantIds, array $warehouseIds): Collection
    {
        if ($variantIds === [] || $warehouseIds === []) {
            return new Collection;
        }

        return StockItem::query()
            ->whereIn('variant_id', $variantIds)
            ->whereIn('warehouse_id', $warehouseIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, StockItem> locked, keyed by id
     */
    public function lockByIds(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        return StockItem::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * @throws InventoryRuleViolation
     */
    public function assertWarehouseUsable(int $warehouseId, bool $inbound): Warehouse
    {
        $warehouse = Warehouse::query()->find($warehouseId)
            ?? throw new InventoryRuleViolation(__('inventory::errors.unknown_warehouse'), 'unknown_warehouse');

        if ($inbound && ! $warehouse->is_active) {
            throw new InventoryRuleViolation(__('inventory::errors.warehouse_inactive'), 'warehouse_inactive');
        }

        return $warehouse;
    }
}
