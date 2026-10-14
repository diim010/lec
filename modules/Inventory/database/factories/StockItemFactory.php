<?php

declare(strict_types=1);

namespace Modules\Inventory\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Raw projection rows for read-side tests. Stock that must be consistent with the ledger is built
 * with StockLedger::receive() instead.
 *
 * @extends Factory<StockItem>
 */
final class StockItemFactory extends Factory
{
    protected $model = StockItem::class;

    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'variant_id' => fake()->unique()->numberBetween(1, 1_000_000),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####')),
        ];
    }
}
