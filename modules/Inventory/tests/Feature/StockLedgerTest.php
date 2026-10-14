<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Infrastructure\Outbox\EventCatalog;
use Modules\Inventory\Application\Actions\VerifyStockProjection;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Application\Data\StockIssueData;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Application\Data\StockTransferData;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Enums\StockMovementType;
use Modules\Inventory\Domain\Exceptions\InsufficientStock;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;

beforeEach(function () {
    $this->ledger = app(StockLedger::class);
    $this->wh = F::warehouse(['code' => 'MSK']);
    $this->wh2 = F::warehouse(['code' => 'BER']);
    $this->variant = F::variant('LEDGER-1');
});

it('receives stock as a movement and projects it onto the stock item', function () {
    $movement = $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '10', 'procurement.goods_receipt', 5, 1500, 'EUR', 'PO-5'));

    expect($movement->type)->toBe(StockMovementType::Receipt)
        ->and($movement->quantity)->toBe('10.0000')
        ->and($movement->balanceAfter)->toBe('10.0000');

    $item = F::item($this->wh, $this->variant);
    expect($item->on_hand)->toBe('10.0000')
        ->and($item->reserved)->toBe('0.0000')
        ->and($item->available)->toBe('10.0000')
        ->and($item->sku)->toBe('LEDGER-1')
        ->and($item->last_movement_id)->toBe($movement->id);

    $row = StockMovement::query()->sole();
    expect($row->unit_cost_amount)->toBe(1500)->and($row->unit_cost_currency)->toBe('EUR')->and($row->reference_type)->toBe('procurement.goods_receipt');
});

it('keeps on_hand equal to the sum of its movements through every operation', function () {
    $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '100'));
    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '30.5'));
    $this->ledger->adjust(new StockAdjustmentData($this->wh->id, $this->variant->id, '-4', 'broken'));
    $this->ledger->adjust(new StockAdjustmentData($this->wh->id, $this->variant->id, '2.25', 'found'));
    $this->ledger->transfer(new StockTransferData($this->wh->id, $this->wh2->id, $this->variant->id, '10'));
    $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '1', type: StockMovementType::Return));

    foreach ([$this->wh, $this->wh2] as $warehouse) {
        $item = F::item($warehouse, $this->variant);
        expect((string) $item->on_hand)->toBe(number_format((float) StockMovement::query()->where('stock_item_id', $item->id)->sum('quantity'), 4, '.', ''));
    }

    expect(F::item($this->wh, $this->variant)->on_hand)->toBe('58.7500')
        ->and(F::item($this->wh2, $this->variant)->on_hand)->toBe('10.0000')
        ->and(app(VerifyStockProjection::class)->handle())->toBe([]);
});

it('detects a drifting projection', function () {
    $item = F::receive($this->wh, $this->variant, '5');
    DB::table('inv_stock_items')->where('id', $item->id)->update(['on_hand' => 9]);

    $drift = app(VerifyStockProjection::class)->handle();

    expect($drift)->toHaveCount(1)->and($drift[0]['field'])->toBe('on_hand')->and($drift[0]['expected'])->toBe('5.0000');
});

it('refuses an issue beyond free stock without backorders and leaves everything untouched', function () {
    F::receive($this->wh, $this->variant, '5');

    expect(fn () => $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '6')))->toThrow(InsufficientStock::class);
    expect(fn () => $this->ledger->issue(new StockIssueData($this->wh2->id, $this->variant->id, '1')))->toThrow(InsufficientStock::class);

    expect(F::item($this->wh, $this->variant)->on_hand)->toBe('5.0000')
        ->and(StockMovement::query()->count())->toBe(1);
});

it('allows going below zero only for stock items that allow backorders', function () {
    $item = F::receive($this->wh, $this->variant, '2');
    $item->forceFill(['backorder_policy' => 'allow'])->save();

    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '5'));

    expect(F::item($this->wh, $this->variant)->on_hand)->toBe('-3.0000');
});

it('requires a reason for adjustments and rejects zero or hostile quantities', function (string $quantity, string $reason, string $code) {
    F::receive($this->wh, $this->variant, '5');

    try {
        $this->ledger->adjust(new StockAdjustmentData($this->wh->id, $this->variant->id, $quantity, $reason));
        $this->fail('expected a rule violation');
    } catch (InventoryRuleViolation $e) {
        expect($e->type)->toBe($code);
    }
})->with([
    'no reason' => ['1', '  ', 'reason_required'],
    'zero' => ['0', 'x', 'invalid_quantity'],
    'exponent' => ['1e5', 'x', 'invalid_quantity'],
    'too many digits' => ['1234567890', 'x', 'invalid_quantity'],
    'too many decimals' => ['1.00001', 'x', 'invalid_quantity'],
    'text' => ['abc', 'x', 'invalid_quantity'],
]);

it('rejects bad receipts: quantity, cost, unknown variant, inactive or unknown warehouse', function () {
    $receive = fn (array $override = []) => $this->ledger->receive(new StockReceiptData(...[
        'warehouseId' => $this->wh->id, 'variantId' => $this->variant->id, 'quantity' => '1', ...$override,
    ]));

    expect(fn () => $receive(['quantity' => '-1']))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['quantity' => '0']))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['unitCostAmount' => 100]))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['unitCostAmount' => -1, 'unitCostCurrency' => 'EUR']))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['unitCostAmount' => 1, 'unitCostCurrency' => 'euro']))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['variantId' => 99999999]))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['warehouseId' => 99999999]))->toThrow(InventoryRuleViolation::class)
        ->and(fn () => $receive(['type' => StockMovementType::Issue]))->toThrow(InventoryRuleViolation::class);

    $off = F::warehouse(['is_active' => false]);
    expect(fn () => $receive(['warehouseId' => $off->id]))->toThrow(InventoryRuleViolation::class);
    expect(StockMovement::query()->count())->toBe(0)->and(StockItem::query()->count())->toBe(0);
});

it('makes every movement idempotent by key and refuses a key reused for something else', function () {
    $first = $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '10', idempotencyKey: 'gr-1'));
    $again = $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '10', idempotencyKey: 'gr-1'));

    expect($again->id)->toBe($first->id)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(F::item($this->wh, $this->variant)->on_hand)->toBe('10.0000');

    expect(fn () => $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '11', idempotencyKey: 'gr-1')))
        ->toThrow(InventoryRuleViolation::class, __('inventory::errors.idempotency_conflict'));

    $t1 = $this->ledger->transfer(new StockTransferData($this->wh->id, $this->wh2->id, $this->variant->id, '4', idempotencyKey: 'tr-1'));
    $t2 = $this->ledger->transfer(new StockTransferData($this->wh->id, $this->wh2->id, $this->variant->id, '4', idempotencyKey: 'tr-1'));

    expect($t2[0]->id)->toBe($t1[0]->id)->and($t2[1]->id)->toBe($t1[1]->id)
        ->and(F::item($this->wh, $this->variant)->on_hand)->toBe('6.0000')
        ->and(F::item($this->wh2, $this->variant)->on_hand)->toBe('4.0000');
});

it('transfers atomically: a failing leg leaves both warehouses untouched', function () {
    F::receive($this->wh, $this->variant, '3');

    expect(fn () => $this->ledger->transfer(new StockTransferData($this->wh->id, $this->wh2->id, $this->variant->id, '5')))->toThrow(InsufficientStock::class);
    expect(fn () => $this->ledger->transfer(new StockTransferData($this->wh->id, $this->wh->id, $this->variant->id, '1')))->toThrow(InventoryRuleViolation::class);

    expect(F::item($this->wh, $this->variant)->on_hand)->toBe('3.0000')
        ->and(StockItem::query()->where('warehouse_id', $this->wh2->id)->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(1);

    [$out, $in] = $this->ledger->transfer(new StockTransferData($this->wh->id, $this->wh2->id, $this->variant->id, '3', 'rebalance'));

    expect($out->type)->toBe(StockMovementType::TransferOut)->and($out->quantity)->toBe('-3.0000')
        ->and($in->type)->toBe(StockMovementType::TransferIn)->and($in->balanceAfter)->toBe('3.0000');
});

it('keeps the ledger append-only at model and database level', function () {
    $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '1'));
    $movement = StockMovement::query()->sole();

    expect(fn () => $movement->update(['reason' => 'tamper']))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class);

    // Each statement runs in a savepoint: a failed statement would otherwise abort the surrounding test transaction.
    expect(fn () => DB::transaction(fn () => DB::table('inv_stock_movements')->where('id', $movement->id)->update(['quantity' => 99])))->toThrow(QueryException::class, 'append-only');
    expect(fn () => DB::transaction(fn () => DB::table('inv_stock_movements')->where('id', $movement->id)->delete()))->toThrow(QueryException::class, 'append-only');
    expect($movement->fresh()->quantity)->toBe('1.0000');
});

it('enforces the stock invariants in the database itself', function () {
    $item = F::receive($this->wh, $this->variant, '5');

    $violate = fn (array $attributes) => fn () => DB::transaction(fn () => DB::table('inv_stock_items')->where('id', $item->id)->update($attributes));

    expect($violate(['reserved' => 6]))->toThrow(QueryException::class, 'inv_stock_items_coverage_chk')
        ->and($violate(['reserved' => -1]))->toThrow(QueryException::class, 'inv_stock_items_reserved_chk')
        ->and($violate(['on_hand' => -1]))->toThrow(QueryException::class)
        ->and($violate(['backorder_policy' => 'maybe']))->toThrow(QueryException::class)
        ->and($violate(['low_stock_threshold' => -2]))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('inv_stock_movements')->insert([
            'public_id' => (string) str()->ulid(), 'stock_item_id' => $item->id, 'warehouse_id' => $this->wh->id, 'variant_id' => $this->variant->id,
            'type' => 'receipt', 'quantity' => 0, 'balance_after' => 5, 'occurred_at' => now(),
        ])))->toThrow(QueryException::class, 'inv_stock_movements_quantity_chk');

    // The same invariant with backorders allowed.
    DB::table('inv_stock_items')->where('id', $item->id)->update(['backorder_policy' => 'allow', 'reserved' => 8]);
    expect(StockItem::query()->find($item->id)->available)->toBe('-3.0000');
});

it('takes row locks when it changes a stock item', function () {
    F::receive($this->wh, $this->variant, '5');
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '1'));

    $locking = array_filter($queries, fn (string $sql): bool => str_contains($sql, 'inv_stock_items') && str_contains($sql, 'for update'));
    expect($locking)->not->toBeEmpty();
});

it('records stock.changed for each movement and stock.low once when crossing the reorder point', function () {
    $item = F::receive($this->wh, $this->variant, '10');
    $item->update(['low_stock_threshold' => '4']);
    DB::table('core_outbox_messages')->delete();

    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '3'));   // 7: above
    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '3'));   // 4: crosses (<= threshold)
    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '1'));   // 3: already low, no second event
    $this->ledger->receive(new StockReceiptData($this->wh->id, $this->variant->id, '10')); // 13: recovers
    $this->ledger->issue(new StockIssueData($this->wh->id, $this->variant->id, '9'));   // 4: crosses again

    $names = DB::table('core_outbox_messages')->orderBy('id')->pluck('name')->all();
    expect(array_count_values($names))->toBe(['inventory.stock.changed' => 5, 'inventory.stock.low' => 2]);

    $low = json_decode(DB::table('core_outbox_messages')->where('name', 'inventory.stock.low')->orderBy('id')->first()->payload, true)['data'];
    expect($low)->toMatchArray(['warehouse_id' => $this->wh->id, 'variant_id' => $this->variant->id, 'sku' => 'LEDGER-1', 'available' => '4.0000', 'threshold' => '4.0000']);

    $changed = json_decode(DB::table('core_outbox_messages')->where('name', 'inventory.stock.changed')->orderBy('id')->first()->payload, true)['data'];
    expect($changed)->toMatchArray(['on_hand' => '7.0000', 'available' => '7.0000', 'movement_type' => 'issue']);
});

it('registers its integration events with webhook aliases', function () {
    $aliases = app(EventCatalog::class)->webhookAliases();

    expect($aliases)->toMatchArray([
        'stock.changed' => 'inventory.stock.changed',
        'stock.low' => 'inventory.stock.low',
        'stock.reserved' => 'inventory.reservation.created',
        'stock.insufficient' => 'inventory.reservation.failed',
    ]);
});
