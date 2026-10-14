<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Builders for stock tests. Stock is always created through the ledger so projections stay consistent.
 */
final class InventoryFixtures
{
    public static function variant(?string $sku = null): ProductVariant
    {
        $product = Product::factory()->active()->configure()->create($sku === null ? [] : ['sku' => $sku]);

        return ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function warehouse(array $attributes = []): Warehouse
    {
        return Warehouse::factory()->create($attributes);
    }

    public static function receive(Warehouse $warehouse, ProductVariant $variant, string $quantity, ?string $key = null): StockItem
    {
        app(StockLedger::class)->receive(new StockReceiptData($warehouse->id, $variant->id, $quantity, idempotencyKey: $key));

        return self::item($warehouse, $variant);
    }

    public static function item(Warehouse $warehouse, ProductVariant $variant): StockItem
    {
        return StockItem::query()->where('warehouse_id', $warehouse->id)->where('variant_id', $variant->id)->firstOrFail();
    }
}
