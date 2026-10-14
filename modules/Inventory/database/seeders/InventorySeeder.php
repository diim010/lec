<?php

declare(strict_types=1);

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Inventory\Application\Actions\SaveWarehouse;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Demo stock for local and testing environments: two warehouses (Moscow, Berlin) serving every channel, an
 * opening receipt of each seeded catalog variant into each warehouse (through the ledger, keyed so re-running
 * adds nothing) and reorder points, with a few deliberately low items. Idempotent.
 */
final class InventorySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        activity()->withoutLogging(function (): void {
            $warehouses = $this->seedWarehouses();
            $this->seedStock($warehouses);
        });
    }

    /**
     * @return array<string, Warehouse>
     */
    private function seedWarehouses(): array
    {
        $definitions = [
            'MSK' => [
                'name' => ['ru' => 'Москва, основной склад', 'en' => 'Moscow main warehouse'],
                'country_code' => 'RU', 'timezone' => 'Europe/Moscow', 'priority' => 10, 'is_default' => true,
                'address' => ['city' => 'Москва', 'postcode' => '115114', 'line1' => 'Дербеневская наб., 7'],
            ],
            'BER' => [
                'name' => ['ru' => 'Берлин, склад ЕС', 'en' => 'Berlin EU warehouse'],
                'country_code' => 'DE', 'timezone' => 'Europe/Berlin', 'priority' => 20, 'is_default' => false,
                'address' => ['city' => 'Berlin', 'postcode' => '12099', 'line1' => 'Oberlandstraße 26'],
            ],
        ];

        $warehouses = [];
        $channelIds = DB::table('loc_channels')->whereNull('deleted_at')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();

        foreach ($definitions as $code => $definition) {
            $warehouse = Warehouse::query()->where('code', $code)->first();

            if ($warehouse === null) {
                $warehouse = SaveWarehouse::make()->handle(null, [...$definition, 'code' => $code, 'is_active' => true]);

                // Channels are assigned only on creation so later manual changes survive a re-seed.
                foreach ($channelIds as $channelId) {
                    DB::table('inv_channel_warehouses')->insertOrIgnore(['channel_id' => $channelId, 'warehouse_id' => $warehouse->id, 'priority' => $definition['priority']]);
                }
            }

            $warehouses[$code] = $warehouse;
        }

        return $warehouses;
    }

    /**
     * @param  array<string, Warehouse>  $warehouses
     */
    private function seedStock(array $warehouses): void
    {
        $ledger = app(StockLedger::class);
        $catalog = app(ProductCatalog::class);

        // The catalog contract has no "list everything" call; the variant table is read by name, ids only.
        DB::table('catalog_product_variants')->where('is_active', true)->whereNull('deleted_at')->orderBy('id')
            ->chunkById(100, function ($variants) use ($warehouses, $ledger, $catalog): void {
                $known = $catalog->findVariants($variants->pluck('id')->map(fn ($id): int => (int) $id)->all());

                foreach ($variants as $variant) {
                    if (! isset($known[$variant->id])) {
                        continue;
                    }

                    // Deterministic pseudo-random level per SKU: roughly one in six is deliberately low.
                    $seed = crc32($variant->sku);
                    $low = $seed % 6 === 0;

                    foreach ($warehouses as $code => $warehouse) {
                        $quantity = $low ? 2 + ($seed % 4) : 25 + (($seed >> 3) % 150) + ($code === 'BER' ? 10 : 0);

                        $ledger->receive(new StockReceiptData(
                            warehouseId: $warehouse->id,
                            variantId: (int) $variant->id,
                            quantity: (string) $quantity,
                            referenceType: 'inventory.seed',
                            reason: 'Opening balance (demo data)',
                            idempotencyKey: "seed:{$code}:{$variant->id}",
                        ));

                        StockItem::query()
                            ->where('warehouse_id', $warehouse->id)->where('variant_id', $variant->id)
                            ->whereNull('low_stock_threshold')
                            ->update(['low_stock_threshold' => 10, 'reorder_quantity' => 100]);
                    }
                }
            });
    }
}
