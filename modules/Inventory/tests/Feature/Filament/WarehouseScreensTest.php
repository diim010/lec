<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use Modules\Inventory\Filament\Resources\Warehouses\Pages\EditWarehouse;
use Modules\Inventory\Filament\Resources\Warehouses\Pages\ListWarehouses;
use Modules\Inventory\Filament\Resources\Warehouses\WarehouseResource;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->channelId = (int) DB::table('loc_channels')->value('id');
    $this->msk = F::warehouse(['code' => 'MSK', 'country_code' => 'RU', 'priority' => 1, 'is_default' => true]);
    $this->actingAs($this->superAdmin());
});

it('lists warehouses with their stock record counts', function () {
    $this->get(WarehouseResource::getUrl('index'))->assertOk();
    F::receive($this->msk, F::variant('W-1'), '1');

    Livewire::test(ListWarehouses::class)->assertOk()->assertCanSeeTableRecords([$this->msk])->assertTableColumnStateSet('stock_items_count', 1, $this->msk);
    expect(WarehouseResource::getRecordTitle($this->msk))->toStartWith('MSK — ');
});

it('creates a warehouse with an address and channel assignments', function () {
    Livewire::test(CreateWarehouse::class)
        ->fillForm([
            'name' => ['ru' => 'Берлин', 'en' => 'Berlin'],
            'code' => 'ber-1',
            'timezone' => 'Europe/Berlin',
            'country_code' => 'DE',
            'address' => ['city' => 'Berlin', 'postcode' => '10115', 'line1' => 'Invalidenstr. 43'],
            'priority' => 5,
            'is_active' => true,
            'is_default' => false,
            'channels' => [['channel_id' => $this->channelId, 'priority' => 2]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $warehouse = Warehouse::query()->where('code', 'BER-1')->sole();
    expect($warehouse->getTranslation('name', 'en'))->toBe('Berlin')
        ->and($warehouse->country_code)->toBe('DE')
        ->and($warehouse->address)->toMatchArray(['city' => 'Berlin', 'postcode' => '10115', 'country_code' => 'DE'])
        ->and(DB::table('inv_channel_warehouses')->where('warehouse_id', $warehouse->id)->where('channel_id', $this->channelId)->value('priority'))->toBe(2);
});

it('validates the warehouse form', function () {
    Livewire::test(CreateWarehouse::class)
        ->fillForm(['name' => ['en' => ''], 'code' => 'bad code', 'country_code' => 'ZZ', 'timezone' => 'UTC', 'priority' => 99999])
        ->call('create')
        ->assertHasFormErrors(['code', 'country_code', 'priority']);

    Livewire::test(CreateWarehouse::class)
        ->fillForm(['name' => ['ru' => 'X', 'en' => 'X'], 'code' => 'msk', 'country_code' => 'RU', 'timezone' => 'UTC', 'priority' => 1])
        ->call('create')
        ->assertHasFormErrors(['code']);

    expect(Warehouse::query()->count())->toBe(1);
});

it('edits a warehouse and replaces its channels, moving the default flag', function () {
    $other = F::warehouse(['code' => 'OTH']);
    DB::table('inv_channel_warehouses')->insert(['channel_id' => $this->channelId, 'warehouse_id' => $other->id, 'priority' => 7]);

    Livewire::test(EditWarehouse::class, ['record' => $other->public_id])
        ->assertFormSet(fn (array $state) => expect($state['code'])->toBe('OTH')->and(array_values($state['channels']))->toEqual([['channel_id' => $this->channelId, 'priority' => 7]]))
        ->fillForm(['is_default' => true, 'priority' => 3, 'channels' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($other->fresh())->is_default->toBeTrue()->priority->toBe(3)
        ->and($this->msk->fresh()->is_default)->toBeFalse()
        ->and(DB::table('inv_channel_warehouses')->where('warehouse_id', $other->id)->count())->toBe(0);
});

it('lets a warehouse keep its own code when editing', function () {
    Livewire::test(EditWarehouse::class, ['record' => $this->msk->public_id])->fillForm(['priority' => 9])->call('save')->assertHasNoFormErrors();

    expect($this->msk->fresh()->priority)->toBe(9);
});

it('deletes an empty warehouse but refuses one with stock or the default one', function () {
    $stocked = F::warehouse(['code' => 'FULL']);
    F::receive($stocked, F::variant('W-2'), '3');
    $empty = F::warehouse(['code' => 'EMPTY']);

    Livewire::test(ListWarehouses::class)->callTableAction('delete', $stocked)->assertNotified();
    expect(Warehouse::query()->where('code', 'FULL')->exists())->toBeTrue();

    Livewire::test(ListWarehouses::class)->assertTableActionHidden('delete', $this->msk);

    Livewire::test(ListWarehouses::class)->callTableAction('delete', $empty)->assertNotified();
    expect(Warehouse::query()->where('code', 'EMPTY')->exists())->toBeFalse()
        ->and(Warehouse::withTrashed()->where('code', 'EMPTY')->exists())->toBeTrue();
});

it('enforces warehouse permissions on screens and actions', function () {
    $this->actingAs($this->userWithPermissions(['inventory.warehouses.view']));

    $this->get(WarehouseResource::getUrl('index'))->assertOk();
    $this->get(WarehouseResource::getUrl('create'))->assertForbidden();
    $this->get(WarehouseResource::getUrl('edit', ['record' => $this->msk]))->assertForbidden();
    Livewire::test(ListWarehouses::class)->assertTableActionHidden('delete', $this->msk)->assertTableActionHidden('edit', $this->msk);

    $this->actingAs($this->userWithPermissions(['catalog.products.view']));
    $this->get(WarehouseResource::getUrl('index'))->assertForbidden();
});
