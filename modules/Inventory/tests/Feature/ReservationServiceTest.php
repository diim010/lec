<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\Actions\SweepExpiredReservations;
use Modules\Inventory\Application\Actions\VerifyStockProjection;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Application\Data\StockAdjustmentData;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Enums\ReservationStatus;
use Modules\Inventory\Domain\Exceptions\InsufficientStock;
use Modules\Inventory\Domain\Exceptions\InventoryRuleViolation;
use Modules\Inventory\Domain\Models\Reservation;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;

beforeEach(function () {
    $this->service = app(ReservationService::class);
    $this->wh1 = F::warehouse(['code' => 'W1', 'priority' => 10]);
    $this->wh2 = F::warehouse(['code' => 'W2', 'priority' => 20]);
    $this->variant = F::variant('RES-1');
    $this->other = F::variant('RES-2');

    $this->reserve = fn (array $lines, int $order = 1, ?int $channel = null, $expires = null) => $this->service->reserve(new ReservationRequest(
        'sales.order', $order,
        array_map(fn (array $l): ReservationLine => new ReservationLine($l[0], $l[1]->id, $l[2]), $lines),
        $channel, $expires,
    ));
    $this->events = fn (string $name) => DB::table('core_outbox_messages')->where('name', $name)->orderBy('id')->get()
        ->map(fn ($m) => json_decode($m->payload, true)['data'])->all();
});

it('reserves a line, raising reserved and lowering available', function () {
    F::receive($this->wh1, $this->variant, '10');

    $result = ($this->reserve)([[101, $this->variant, '4']]);

    expect($result->ok)->toBeTrue()->and($result->reservations)->toHaveCount(1)->and($result->shortages)->toBe([]);

    $item = F::item($this->wh1, $this->variant);
    expect($item->reserved)->toBe('4.0000')->and($item->available)->toBe('6.0000')->and($item->on_hand)->toBe('10.0000');

    $reservation = Reservation::query()->sole();
    expect($reservation->status)->toBe(ReservationStatus::Active)->and($reservation->source_line_id)->toBe(101)->and($reservation->warehouse_id)->toBe($this->wh1->id);

    expect(($this->events)('inventory.reservation.created'))->toEqual([[
        'source_type' => 'sales.order', 'source_id' => 1,
        'reservations' => [['line_id' => 101, 'warehouse_id' => $this->wh1->id, 'variant_id' => $this->variant->id, 'quantity' => '4.0000']],
    ]]);
});

it('is idempotent per source line: asking again changes nothing', function () {
    F::receive($this->wh1, $this->variant, '10');

    ($this->reserve)([[101, $this->variant, '4']]);
    $again = ($this->reserve)([[101, $this->variant, '4']]);

    expect($again->ok)->toBeTrue()->and($again->alreadyReserved)->toBeTrue()
        ->and(Reservation::query()->count())->toBe(1)
        ->and(F::item($this->wh1, $this->variant)->reserved)->toBe('4.0000')
        ->and(($this->events)('inventory.reservation.created'))->toHaveCount(1);
});

it('prefers one warehouse for a line, then splits across warehouses by priority', function () {
    F::receive($this->wh1, $this->variant, '3');
    F::receive($this->wh2, $this->variant, '8');

    // fits in W2 alone although W1 has priority: a single shipment beats splitting
    ($this->reserve)([[1, $this->variant, '5']], order: 1);
    expect(Reservation::query()->where('source_id', 1)->sole()->warehouse_id)->toBe($this->wh2->id);

    // W1 has 3, W2 has 3 free: 6 must split, W1 first
    $result = ($this->reserve)([[2, $this->variant, '6']], order: 2);
    $rows = Reservation::query()->where('source_id', 2)->orderBy('warehouse_id')->get();

    expect($result->ok)->toBeTrue()
        ->and($rows->pluck('warehouse_id')->all())->toBe([$this->wh1->id, $this->wh2->id])
        ->and($rows->pluck('quantity')->all())->toBe(['3.0000', '3.0000'])
        ->and(F::item($this->wh1, $this->variant)->available)->toBe('0.0000')
        ->and(F::item($this->wh2, $this->variant)->available)->toBe('0.0000');
});

it('respects the channel to warehouse mapping and its priorities', function () {
    F::receive($this->wh1, $this->variant, '5');
    F::receive($this->wh2, $this->variant, '5');
    DB::table('inv_channel_warehouses')->insert([
        ['channel_id' => 7, 'warehouse_id' => $this->wh2->id, 'priority' => 1],
        ['channel_id' => 7, 'warehouse_id' => $this->wh1->id, 'priority' => 2],
        ['channel_id' => 8, 'warehouse_id' => $this->wh1->id, 'priority' => 1],
    ]);

    ($this->reserve)([[1, $this->variant, '2']], order: 1, channel: 7);
    ($this->reserve)([[2, $this->variant, '2']], order: 2, channel: 8);
    ($this->reserve)([[3, $this->variant, '2']], order: 3, channel: 999); // unmapped channel: every active warehouse, W1 first

    expect(Reservation::query()->orderBy('source_id')->pluck('warehouse_id')->all())->toBe([$this->wh2->id, $this->wh1->id, $this->wh1->id]);

    // channel 8 only sees W1 (1 left): 2 more units cannot be served from W2
    $short = ($this->reserve)([[4, $this->variant, '2']], order: 4, channel: 8);
    expect($short->ok)->toBeFalse()->and($short->shortages[0]->available)->toBe('1');

    $this->wh1->update(['is_active' => false]);
    expect(($this->reserve)([[5, $this->variant, '1']], order: 5, channel: 8)->ok)->toBeFalse();
});

it('fails all-or-nothing on a shortage: typed result, no partial reservation, failed event', function () {
    F::receive($this->wh1, $this->variant, '5');
    F::receive($this->wh1, $this->other, '1');

    $result = ($this->reserve)([[1, $this->variant, '5'], [2, $this->other, '2']]);

    expect($result->ok)->toBeFalse()
        ->and($result->reservations)->toBe([])
        ->and($result->shortages)->toHaveCount(1)
        ->and($result->shortages[0]->lineId)->toBe(2)
        ->and($result->shortages[0]->requested)->toBe('2')
        ->and($result->shortages[0]->available)->toBe('1')
        ->and(Reservation::query()->count())->toBe(0)
        ->and(F::item($this->wh1, $this->variant)->reserved)->toBe('0.0000')
        ->and(($this->events)('inventory.reservation.created'))->toBe([])
        ->and(($this->events)('inventory.reservation.failed'))->toEqual([[
            'source_type' => 'sales.order', 'source_id' => 1,
            'shortages' => [['line_id' => 2, 'variant_id' => $this->other->id, 'requested' => '2', 'available' => '1']],
        ]]);
});

it('reports every short line and treats a variant that was never stocked as zero', function () {
    $result = ($this->reserve)([[1, $this->variant, '1'], [2, $this->other, '1']]);

    expect($result->ok)->toBeFalse()->and(array_map(fn ($s) => $s->lineId, $result->shortages))->toBe([1, 2])
        ->and($result->shortages[0]->available)->toBe('0');
});

it('accounts for two lines of the same variant within one document', function () {
    F::receive($this->wh1, $this->variant, '5');

    expect(($this->reserve)([[1, $this->variant, '3'], [2, $this->variant, '3']])->ok)->toBeFalse();
    expect(($this->reserve)([[1, $this->variant, '3'], [2, $this->variant, '2']])->ok)->toBeTrue()
        ->and(F::item($this->wh1, $this->variant)->reserved)->toBe('5.0000');
});

it('lets the last unit go to exactly one of two competing orders', function () {
    F::receive($this->wh1, $this->variant, '1');

    $first = ($this->reserve)([[1, $this->variant, '1']], order: 1);
    $second = ($this->reserve)([[2, $this->variant, '1']], order: 2);

    expect($first->ok)->toBeTrue()->and($second->ok)->toBeFalse()
        ->and(F::item($this->wh1, $this->variant)->reserved)->toBe('1.0000')
        ->and(F::item($this->wh1, $this->variant)->available)->toBe('0.0000');
});

it('serialises per document and per stock item with locks and survives DB-level overselling attempts', function () {
    F::receive($this->wh1, $this->variant, '1');
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = strtolower($query->sql);
    });

    ($this->reserve)([[1, $this->variant, '1']]);

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'pg_advisory_xact_lock')))->not->toBeEmpty()
        ->and(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'inv_stock_items') && str_contains($sql, 'for update')))->not->toBeEmpty();

    // A writer that bypassed the service (the race the locks prevent) is stopped by the CHECK constraint.
    $item = F::item($this->wh1, $this->variant);
    expect(fn () => DB::transaction(fn () => DB::table('inv_stock_items')->where('id', $item->id)->update(['reserved' => 2])))
        ->toThrow(QueryException::class, 'inv_stock_items_coverage_chk');
});

it('backorders the remainder on a warehouse that allows it', function () {
    F::receive($this->wh1, $this->variant, '2')->update(['backorder_policy' => 'allow']);

    $result = ($this->reserve)([[1, $this->variant, '5']]);

    expect($result->ok)->toBeTrue();
    $item = F::item($this->wh1, $this->variant);
    expect($item->reserved)->toBe('5.0000')->and($item->available)->toBe('-3.0000')
        ->and(Reservation::query()->sole()->quantity)->toBe('5.0000');
});

it('releases a document: reserved goes back, rows are marked, and a second release is a no-op', function () {
    F::receive($this->wh1, $this->variant, '10');
    ($this->reserve)([[1, $this->variant, '4'], [2, $this->variant, '3']]);

    $this->service->release('sales.order', 1, 'order cancelled');
    $this->service->release('sales.order', 1, 'order cancelled');

    expect(F::item($this->wh1, $this->variant)->reserved)->toBe('0.0000')
        ->and(Reservation::query()->pluck('status')->unique()->all())->toBe([ReservationStatus::Released])
        ->and(Reservation::query()->first()->release_reason)->toBe('order cancelled')
        ->and(($this->events)('inventory.reservation.released'))->toEqual([['source_type' => 'sales.order', 'source_id' => 1, 'reason' => 'order cancelled']]);

    // freed stock can be reserved again, reusing the released rows
    expect(($this->reserve)([[1, $this->variant, '10']])->ok)->toBeTrue()
        ->and(Reservation::query()->count())->toBe(2)
        ->and(F::item($this->wh1, $this->variant)->reserved)->toBe('10.0000');
});

it('commits a reservation: shipping lowers on_hand and reserved together and writes an issue movement', function () {
    F::receive($this->wh1, $this->variant, '10');
    ($this->reserve)([[1, $this->variant, '4']]);

    $this->service->consume('sales.order', 1, '1.5', 'ship-1');

    $item = F::item($this->wh1, $this->variant);
    expect($item->on_hand)->toBe('8.5000')->and($item->reserved)->toBe('2.5000')->and($item->available)->toBe('6.0000');

    $movement = StockMovement::query()->where('type', 'issue')->sole();
    expect($movement->quantity)->toBe('-1.5000')->and($movement->reference_type)->toBe('sales.order')->and($movement->reference_id)->toBe(1)->and($movement->balance_after)->toBe('8.5000');
    expect(Reservation::query()->sole())->consumed_quantity->toBe('1.5000')->status->toBe(ReservationStatus::Active);

    // same key: replay is a no-op
    $this->service->consume('sales.order', 1, '1.5', 'ship-1');
    expect(F::item($this->wh1, $this->variant)->on_hand)->toBe('8.5000');

    $this->service->consume('sales.order', 1, '2.5', 'ship-2');
    expect(Reservation::query()->sole()->status)->toBe(ReservationStatus::Consumed)
        ->and(F::item($this->wh1, $this->variant))->on_hand->toBe('6.0000')->reserved->toBe('0.0000')
        ->and(app(VerifyStockProjection::class)->handle())->toBe([]);
});

it('refuses to consume more than reserved or something that was never reserved', function () {
    F::receive($this->wh1, $this->variant, '10');
    ($this->reserve)([[1, $this->variant, '2']]);

    expect(fn () => $this->service->consume('sales.order', 1, '3'))->toThrow(InventoryRuleViolation::class, '2')
        ->and(fn () => $this->service->consume('sales.order', 55, '1'))->toThrow(InventoryRuleViolation::class)
        ->and(F::item($this->wh1, $this->variant)->on_hand)->toBe('10.0000');
});

it('keeps what already shipped when a partly shipped order is released', function () {
    F::receive($this->wh1, $this->variant, '10');
    ($this->reserve)([[1, $this->variant, '4']]);
    $this->service->consume('sales.order', 1, '1');

    $this->service->release('sales.order', 1, 'cancelled after partial shipment');

    $reservation = Reservation::query()->sole();
    expect($reservation->status)->toBe(ReservationStatus::Consumed)->and($reservation->quantity)->toBe('1.0000')
        ->and(F::item($this->wh1, $this->variant))->on_hand->toBe('9.0000')->reserved->toBe('0.0000');
});

it('stops an adjustment that would undercut reserved stock', function () {
    F::receive($this->wh1, $this->variant, '10');
    ($this->reserve)([[1, $this->variant, '8']]);

    expect(fn () => app(StockLedger::class)->adjust(new StockAdjustmentData($this->wh1->id, $this->variant->id, '-3', 'lost')))->toThrow(InsufficientStock::class);
    app(StockLedger::class)->adjust(new StockAdjustmentData($this->wh1->id, $this->variant->id, '-2', 'lost'));

    expect(F::item($this->wh1, $this->variant)->available)->toBe('0.0000');
});

it('sweeps expired reservations back into stock and leaves live ones alone', function () {
    F::receive($this->wh1, $this->variant, '10');
    ($this->reserve)([[1, $this->variant, '2']], order: 1, expires: now()->addHour());
    ($this->reserve)([[2, $this->variant, '3']], order: 2, expires: now()->addHour());
    ($this->reserve)([[3, $this->variant, '1']], order: 3); // no expiry

    $this->travel(2)->hours();
    $swept = app(SweepExpiredReservations::class)->handle();
    $again = app(SweepExpiredReservations::class)->handle();

    expect($swept)->toBe(2)->and($again)->toBe(0)
        ->and(Reservation::query()->where('status', 'expired')->count())->toBe(2)
        ->and(Reservation::query()->where('status', 'active')->sole()->source_id)->toBe(3)
        ->and(F::item($this->wh1, $this->variant)->reserved)->toBe('1.0000')
        ->and(($this->events)('inventory.reservation.released'))->toHaveCount(2)
        ->and(($this->events)('inventory.reservation.released')[0]['reason'])->toBe('expired');
});

it('applies the configured default expiry to reservations', function () {
    config(['inventory.reservation_ttl_minutes' => 30]);
    F::receive($this->wh1, $this->variant, '10');

    ($this->reserve)([[1, $this->variant, '1']]);

    expect(Reservation::query()->sole()->expires_at->between(now()->addMinutes(29), now()->addMinutes(31)))->toBeTrue();
});

it('rejects hostile reservation requests without touching stock', function (array $lines, int $order) {
    F::receive($this->wh1, $this->variant, '10');
    $request = new ReservationRequest('sales.order', $order, array_map(fn (array $l): ReservationLine => new ReservationLine($l[0], $this->variant->id, $l[1]), $lines));

    expect(fn () => $this->service->reserve($request))->toThrow(InventoryRuleViolation::class)
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    'negative quantity' => [[[1, '-1']], 1],
    'zero quantity' => [[[1, '0']], 1],
    'exponent' => [[[1, '1e3']], 1],
    'duplicate line ids' => [[[1, '1'], [1, '1']], 1],
    'line id zero' => [[[0, '1']], 1],
    'order id zero' => [[[1, '1']], 0],
]);

it('caps the number of lines of one reservation', function () {
    config(['inventory.max_reservation_lines' => 2]);
    $lines = array_map(fn (int $i): ReservationLine => new ReservationLine($i, $this->variant->id, '1'), [1, 2, 3]);

    expect(fn () => $this->service->reserve(new ReservationRequest('sales.order', 1, $lines)))->toThrow(InventoryRuleViolation::class);
});

it('keeps reserved equal to the active reservations through a mixed workload', function () {
    F::receive($this->wh1, $this->variant, '20');
    F::receive($this->wh2, $this->variant, '20');

    ($this->reserve)([[1, $this->variant, '15']], order: 1);
    ($this->reserve)([[2, $this->variant, '12']], order: 2);
    ($this->reserve)([[3, $this->variant, '20']], order: 3);   // fails
    $this->service->consume('sales.order', 1, '5');
    $this->service->release('sales.order', 2);
    ($this->reserve)([[4, $this->variant, '9']], order: 4);

    expect(app(VerifyStockProjection::class)->handle())->toBe([])
        ->and((float) DB::table('inv_stock_items')->sum('reserved'))->toBe((float) DB::table('inv_reservations')->where('status', 'active')->selectRaw('sum(quantity - consumed_quantity) as s')->value('s'));
});
