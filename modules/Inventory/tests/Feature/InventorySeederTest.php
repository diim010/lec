<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Database\Seeders\CatalogSeeder;
use Modules\Core\Modules\ModuleRegistry;
use Modules\Inventory\Application\Actions\VerifyStockProjection;
use Modules\Inventory\Database\Seeders\InventorySeeder;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->seed(CatalogSeeder::class);
});

it('is picked up by the module seeder convention', function () {
    expect(app(ModuleRegistry::class)->seeders())->toContain(InventorySeeder::class);
});

it('seeds Moscow and Berlin serving every channel and stocks every seeded variant through the ledger', function () {
    $this->seed(InventorySeeder::class);

    expect(Warehouse::query()->orderBy('code')->pluck('code')->all())->toBe(['BER', 'MSK'])
        ->and(Warehouse::query()->where('is_default', true)->pluck('code')->all())->toBe(['MSK'])
        ->and(Warehouse::query()->where('code', 'MSK')->first()->country_code)->toBe('RU')
        ->and(Warehouse::query()->where('code', 'BER')->first()->address['city'])->toBe('Berlin');

    $variants = DB::table('catalog_product_variants')->where('is_active', true)->whereNull('deleted_at')->count();
    $channels = DB::table('loc_channels')->whereNull('deleted_at')->count();

    expect($variants)->toBeGreaterThan(20)
        ->and(StockItem::query()->count())->toBe($variants * 2)
        ->and(StockMovement::query()->count())->toBe($variants * 2)
        ->and(DB::table('inv_channel_warehouses')->count())->toBe($channels * 2)
        ->and(app(VerifyStockProjection::class)->handle())->toBe([]);

    $low = StockItem::query()->lowStock()->count();
    expect($low)->toBeGreaterThan(0)->and($low)->toBeLessThan($variants);
});

it('is idempotent: running twice changes nothing', function () {
    $this->seed(InventorySeeder::class);
    $before = [Warehouse::query()->count(), StockItem::query()->count(), StockMovement::query()->count(), (string) StockItem::query()->sum('on_hand')];

    $this->seed(InventorySeeder::class);

    expect([Warehouse::query()->count(), StockItem::query()->count(), StockMovement::query()->count(), (string) StockItem::query()->sum('on_hand')])->toBe($before);
});

it('does not touch warehouses an operator already configured', function () {
    $this->seed(InventorySeeder::class);
    $msk = Warehouse::query()->where('code', 'MSK')->first();
    DB::table('inv_channel_warehouses')->where('warehouse_id', $msk->id)->delete();
    $msk->update(['priority' => 55]);

    $this->seed(InventorySeeder::class);

    expect($msk->fresh()->priority)->toBe(55)->and(DB::table('inv_channel_warehouses')->where('warehouse_id', $msk->id)->count())->toBe(0);
});

it('seeds nothing outside local and testing environments', function () {
    app()->detectEnvironment(fn () => 'production');

    app(InventorySeeder::class)->run();

    expect(Warehouse::query()->count())->toBe(0);
});
