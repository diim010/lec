<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Core\Filament\Clusters\WarehouseCluster;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Application\Data\StockIssueData;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Filament\Resources\StockItems\Pages\ListStockItems;
use Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use Modules\Inventory\Filament\Resources\StockMovements\Pages\ListStockMovements;
use Modules\Inventory\Filament\Resources\StockMovements\StockMovementResource;
use Modules\Inventory\Filament\Support\StockLookups;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    StockLookups::flush();
    $this->seed(LocalizationSeeder::class);
    $this->msk = F::warehouse(['code' => 'MSK', 'priority' => 1]);
    $this->ber = F::warehouse(['code' => 'BER', 'priority' => 2]);
    $this->a = F::variant('SKU-A');
    $this->b = F::variant('SKU-B');
    $this->aMsk = F::receive($this->msk, $this->a, '10');
    $this->aBer = F::receive($this->ber, $this->a, '3');
    $this->bMsk = F::receive($this->msk, $this->b, '1');
    $this->aBer->update(['low_stock_threshold' => '5']);
    $this->actingAs($this->superAdmin());
    // Filters and search persist in the session (docs/ux/admin-ia.md §3.5): start every component from a clean slate.
    $this->list = fn (string $page) => Livewire::test($page)->resetTableFilters()->searchTable(null);
});

describe('stock list', function () {
    it('renders in the warehouse cluster with on hand, reserved and available', function () {
        $this->get(StockItemResource::getUrl('index'))->assertOk();
        app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $this->a->id, '4')]));

        Livewire::test(ListStockItems::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$this->aMsk, $this->aBer, $this->bMsk])
            ->assertTableColumnFormattedStateSet('on_hand', '10', $this->aMsk->fresh())
            ->assertTableColumnFormattedStateSet('reserved', '4', $this->aMsk->fresh())
            ->assertTableColumnFormattedStateSet('available', '6', $this->aMsk->fresh());

        expect(StockItemResource::getCluster())->toBe(WarehouseCluster::class)
            ->and(StockMovementResource::getCluster())->toBe(WarehouseCluster::class)
            ->and(StockItemResource::canCreate())->toBeFalse();
    });

    it('shows the low-stock count as a danger navigation badge', function () {
        expect(StockItemResource::getNavigationBadge())->toBe('1')->and(StockItemResource::getNavigationBadgeColor())->toBe('danger');

        $this->aBer->update(['low_stock_threshold' => null]);
        expect(StockItemResource::getNavigationBadge())->toBeNull();
    });

    it('splits the list into tabs', function () {
        $ids = fn (string $tab) => ($this->list)(ListStockItems::class)->set('activeTab', $tab);

        $ids('low')->assertCanSeeTableRecords([$this->aBer])->assertCanNotSeeTableRecords([$this->aMsk, $this->bMsk]);
        $ids('reserved')->assertCountTableRecords(0);

        app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $this->b->id, '1')]));
        $ids('reserved')->assertCanSeeTableRecords([$this->bMsk]);
        $ids('out')->assertCanSeeTableRecords([$this->bMsk])->assertCanNotSeeTableRecords([$this->aMsk]);

        $this->aMsk->update(['backorder_policy' => 'allow']);
        app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 2, [new ReservationLine(2, $this->a->id, '14')]));
        $ids('negative')->assertCanSeeTableRecords([$this->aMsk])->assertCanNotSeeTableRecords([$this->bMsk]);
    });

    it('searches by SKU and filters by warehouse and low stock', function () {
        ($this->list)(ListStockItems::class)->searchTable('SKU-B')->assertCanSeeTableRecords([$this->bMsk])->assertCountTableRecords(1);

        ($this->list)(ListStockItems::class)->filterTable('warehouse_id', [$this->ber->id])
            ->assertCanSeeTableRecords([$this->aBer])->assertCanNotSeeTableRecords([$this->aMsk, $this->bMsk]);

        ($this->list)(ListStockItems::class)->filterTable('low_stock', true)
            ->assertCanSeeTableRecords([$this->aBer])->assertCountTableRecords(1);
    });

    it('groups by warehouse', function () {
        Livewire::test(ListStockItems::class)->set('tableGrouping', 'warehouse_id')->assertOk()->assertCanSeeTableRecords([$this->aMsk, $this->aBer]);
    });

    it('adjusts stock through a modal and writes a ledger movement with the reason', function () {
        Livewire::test(ListStockItems::class)
            ->callTableAction('adjust', $this->aMsk, ['direction' => 'decrease', 'quantity' => '4', 'reason' => 'damaged', 'comment' => 'dropped pallet'])
            ->assertHasNoTableActionErrors();

        $movement = StockMovement::query()->latest('id')->first();
        expect($this->aMsk->fresh()->on_hand)->toBe('6.0000')
            ->and($movement->quantity)->toBe('-4.0000')
            ->and($movement->type->value)->toBe('adjustment')
            ->and($movement->reason)->toBe(__('inventory::stock.reasons.damaged').': dropped pallet')
            ->and($movement->created_by)->toBe(auth()->id());

        Livewire::test(ListStockItems::class)
            ->callTableAction('adjust', $this->aMsk, ['direction' => 'increase', 'quantity' => '1.5', 'reason' => 'found', 'comment' => ''])
            ->assertHasNoTableActionErrors();
        expect($this->aMsk->fresh()->on_hand)->toBe('7.5000');
    });

    it('validates the adjustment form and never lets a bad value through', function (array $data, array $errors) {
        Livewire::test(ListStockItems::class)->callTableAction('adjust', $this->aMsk, $data)->assertHasTableActionErrors($errors);

        expect($this->aMsk->fresh()->on_hand)->toBe('10.0000');
    })->with([
        'no quantity' => [['direction' => 'increase', 'reason' => 'found'], ['quantity']],
        'exponent' => [['direction' => 'increase', 'quantity' => '1e3', 'reason' => 'found'], ['quantity']],
        'zero' => [['direction' => 'increase', 'quantity' => '0', 'reason' => 'found'], ['quantity']],
        'no reason' => [['direction' => 'increase', 'quantity' => '1'], ['reason']],
        'other needs a comment' => [['direction' => 'increase', 'quantity' => '1', 'reason' => 'other', 'comment' => ''], ['comment']],
    ]);

    it('turns a refused adjustment into a notification instead of an error', function () {
        app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $this->a->id, '8')]));

        Livewire::test(ListStockItems::class)
            ->callTableAction('adjust', $this->aMsk, ['direction' => 'decrease', 'quantity' => '5', 'reason' => 'lost', 'comment' => ''])
            ->assertNotified();

        expect($this->aMsk->fresh()->on_hand)->toBe('10.0000');
    });

    it('transfers stock to another warehouse and keeps the source out of the destination list', function () {
        Livewire::test(ListStockItems::class)
            ->callTableAction('transfer', $this->aMsk, ['to_warehouse_id' => $this->msk->id, 'quantity' => '1'])
            ->assertHasTableActionErrors(['to_warehouse_id']);

        Livewire::test(ListStockItems::class)
            ->callTableAction('transfer', $this->aMsk, ['to_warehouse_id' => $this->ber->id, 'quantity' => '4', 'reason' => 'rebalance'])
            ->assertHasNoTableActionErrors();

        expect($this->aMsk->fresh()->on_hand)->toBe('6.0000')->and($this->aBer->fresh()->on_hand)->toBe('7.0000');

        Livewire::test(ListStockItems::class)
            ->callTableAction('transfer', $this->aMsk, ['to_warehouse_id' => $this->ber->id, 'quantity' => '99'])
            ->assertNotified();
        expect($this->aMsk->fresh()->on_hand)->toBe('6.0000');
    });

    it('edits reorder point and backorder policy, and refuses to disable backorders while oversold', function () {
        Livewire::test(ListStockItems::class)
            ->callTableAction('settings', $this->bMsk, ['low_stock_threshold' => '2', 'reorder_quantity' => '50', 'backorder_policy' => 'allow'])
            ->assertHasNoTableActionErrors();
        expect($this->bMsk->fresh())->low_stock_threshold->toBe('2.0000')->reorder_quantity->toBe('50.0000')->backorder_policy->value->toBe('allow');

        app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $this->b->id, '3')]));
        Livewire::test(ListStockItems::class)
            ->callTableAction('settings', $this->bMsk, ['low_stock_threshold' => '', 'reorder_quantity' => '', 'backorder_policy' => 'deny'])
            ->assertNotified();
        expect($this->bMsk->fresh()->backorder_policy->value)->toBe('allow');
    });

    it('receives stock from the header, including the first stock of a SKU in a warehouse', function () {
        Livewire::test(ListStockItems::class)
            ->callAction('receive', ['warehouse_id' => $this->ber->id, 'variant_id' => $this->b->id, 'quantity' => '12', 'reason' => 'PO-9'])
            ->assertHasNoActionErrors();

        $item = F::item($this->ber, $this->b);
        expect($item->on_hand)->toBe('12.0000')->and($item->sku)->toBe('SKU-B');

        Livewire::test(ListStockItems::class)
            ->callAction('receive', ['warehouse_id' => $this->ber->id, 'variant_id' => $this->b->id, 'quantity' => '-1'])
            ->assertHasActionErrors(['quantity']);

        $off = F::warehouse(['code' => 'OFF', 'is_active' => false]);
        Livewire::test(ListStockItems::class)->callAction('receive', ['warehouse_id' => $off->id, 'variant_id' => $this->b->id, 'quantity' => '1'])->assertHasActionErrors(['warehouse_id']);
    });

    it('shows the latest movements of an item in a slide-over', function () {
        app(StockLedger::class)->adjust(new StockAdjustmentData($this->msk->id, $this->a->id, '-2', 'lost pallet'));
        Livewire::test(ListStockItems::class)->mountTableAction('movements', $this->aMsk)->assertOk();

        $html = view('inventory::filament.item-movements', ['movements' => $this->aMsk->movements()->latest('id')->get()])->render();

        expect($html)->toContain(__('inventory::enums.movement_type.adjustment'), 'lost pallet', '+10', '-2', __('inventory::movements.system'));
        expect(view('inventory::filament.item-movements', ['movements' => collect()])->render())->toContain(__('inventory::stock.movements_panel.empty'));
    });

    it('offers variant search by SKU with product names', function () {
        expect(StockLookups::searchVariants('sku-a'))->toHaveCount(1)->and(array_values(StockLookups::searchVariants('SKU-'))[0])->toStartWith('SKU-A')
            ->and(StockLookups::searchVariants('%'))->toBe([]);
    });
});

describe('authorization', function () {
    it('hides every stock action from a view-only user and refuses a forged call', function () {
        $this->actingAs($this->userWithPermissions(['inventory.stock.view']));

        Livewire::test(ListStockItems::class)->assertOk()
            ->assertTableActionHidden('adjust', $this->aMsk)
            ->assertTableActionHidden('transfer', $this->aMsk)
            ->assertTableActionHidden('settings', $this->aMsk)
            ->assertActionHidden('receive');

        // A forged Livewire call cannot reach an action the user is not authorised for.
        Livewire::test(ListStockItems::class)
            ->call('mountTableAction', 'adjust', (string) $this->aMsk->getKey())
            ->call('callMountedAction', ['direction' => 'decrease', 'quantity' => '5', 'reason' => 'lost']);
        expect($this->aMsk->fresh()->on_hand)->toBe('10.0000');
    });

    it('grants each action by its own permission', function () {
        $this->actingAs($this->userWithPermissions(['inventory.stock.view', 'inventory.stock.transfer', 'inventory.movements.view']));

        Livewire::test(ListStockItems::class)
            ->assertTableActionVisible('transfer', $this->aMsk)
            ->assertTableActionHidden('adjust', $this->aMsk)
            ->assertTableActionHidden('settings', $this->aMsk)
            ->assertTableActionVisible('movements', $this->aMsk);
    });

    it('checks the update ability per record in the bulk action', function () {
        $this->actingAs($this->userWithPermissions(['inventory.stock.view']));

        Livewire::test(ListStockItems::class)->callTableBulkAction('setReorderPoint', [$this->aMsk, $this->bMsk], ['low_stock_threshold' => '99']);

        expect($this->aMsk->fresh()->low_stock_threshold)->toBeNull()->and($this->bMsk->fresh()->low_stock_threshold)->toBeNull();

        $this->actingAs($this->userWithPermissions(['inventory.stock.view', 'inventory.stock.update']));
        Livewire::test(ListStockItems::class)->callTableBulkAction('setReorderPoint', [$this->aMsk, $this->bMsk], ['low_stock_threshold' => '9']);

        expect($this->aMsk->fresh()->low_stock_threshold)->toBe('9.0000')->and($this->bMsk->fresh()->low_stock_threshold)->toBe('9.0000');

        Livewire::test(ListStockItems::class)->callTableBulkAction('setReorderPoint', [$this->aMsk], ['low_stock_threshold' => '-3'])->assertHasTableBulkActionErrors(['low_stock_threshold']);
    });

    it('denies the screens to users without the view permission', function () {
        $this->actingAs($this->userWithPermissions(['catalog.products.view']));

        $this->get(StockItemResource::getUrl('index'))->assertForbidden();
        $this->get(StockMovementResource::getUrl('index'))->assertForbidden();
        expect(StockItemResource::canViewAny())->toBeFalse();
    });
});

describe('movements', function () {
    it('lists the ledger newest first with type badges, cursor pagination and no create/edit', function () {
        $this->get(StockMovementResource::getUrl('index'))->assertOk();
        $movements = StockMovement::query()->orderByDesc('id')->get();

        ($this->list)(ListStockMovements::class)
            ->assertOk()
            ->assertCanSeeTableRecords($movements, inOrder: true)
            ->assertTableColumnFormattedStateSet('quantity', '+10', $movements->firstWhere('quantity', '10.0000'));

        expect(StockMovementResource::canCreate())->toBeFalse()
            ->and(array_keys(StockMovementResource::getPages()))->toBe(['index']);
    });

    it('filters by type, warehouse and date and searches by SKU', function () {
        app(StockLedger::class)->issue(new StockIssueData($this->msk->id, $this->a->id, '1'));
        $issue = StockMovement::query()->where('type', 'issue')->sole();

        ($this->list)(ListStockMovements::class)->filterTable('type', ['issue'])->assertCanSeeTableRecords([$issue])->assertCountTableRecords(1);
        ($this->list)(ListStockMovements::class)->filterTable('warehouse_id', $this->ber->id)->assertCountTableRecords(1);
        ($this->list)(ListStockMovements::class)->searchTable('SKU-B')->assertCountTableRecords(1);
        ($this->list)(ListStockMovements::class)->filterTable('occurred', ['from' => now()->addDay()->toDateString(), 'until' => null])->assertCountTableRecords(0);
        ($this->list)(ListStockMovements::class)->filterTable('occurred', ['from' => null, 'until' => now()->toDateString()])->assertCountTableRecords(4);
    });

    it('reverses an adjustment once with a reason, as a new opposite movement', function () {
        app(StockLedger::class)->adjust(new StockAdjustmentData($this->msk->id, $this->a->id, '-3', 'lost'));
        $adjustment = StockMovement::query()->where('type', 'adjustment')->sole();
        $receipt = StockMovement::query()->where('type', 'receipt')->first();

        ($this->list)(ListStockMovements::class)->assertTableActionHidden('reverse', $receipt)->assertTableActionVisible('reverse', $adjustment);

        ($this->list)(ListStockMovements::class)->callTableAction('reverse', $adjustment, ['reason' => 'counted wrong'])->assertHasNoTableActionErrors();
        $reversal = StockMovement::query()->latest('id')->first();
        expect($reversal->quantity)->toBe('3.0000')->and($reversal->reference_type)->toBe('inventory.movement_reversal')->and($reversal->reference_id)->toBe($adjustment->id)
            ->and($this->aMsk->fresh()->on_hand)->toBe('10.0000');

        ($this->list)(ListStockMovements::class)->callTableAction('reverse', $adjustment, ['reason' => 'again'])->assertNotified();
        expect(StockMovement::query()->where('type', 'adjustment')->count())->toBe(2);
        ($this->list)(ListStockMovements::class)->callTableAction('reverse', $adjustment, ['reason' => 'x'])->assertHasTableActionErrors(['reason']);
    });

    it('hides the reverse action from users who cannot adjust', function () {
        app(StockLedger::class)->adjust(new StockAdjustmentData($this->msk->id, $this->a->id, '-3', 'lost'));
        $adjustment = StockMovement::query()->where('type', 'adjustment')->sole();
        $this->actingAs($this->userWithPermissions(['inventory.movements.view']));

        ($this->list)(ListStockMovements::class)->assertOk()->assertTableActionHidden('reverse', $adjustment);
    });
});
