<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Models\Reservation;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;

it('schedules the reservation sweeper and the missed-order catch-up', function () {
    $names = collect(app(Schedule::class)->events())->map(fn ($event): ?string => $event->description)->filter()->all();

    expect($names)->toContain('inventory:expire-reservations', 'inventory:reserve-missed-orders');
});

it('expires reservations from the console', function () {
    $wh = F::warehouse();
    $variant = F::variant();
    F::receive($wh, $variant, '5');
    app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $variant->id, '2')], expiresAt: now()->subMinute()));

    $this->artisan('inventory:expire-reservations')->expectsOutputToContain('1 document')->assertSuccessful();

    expect(Reservation::query()->sole()->status->value)->toBe('expired')->and(F::item($wh, $variant)->reserved)->toBe('0.0000');
});

it('verifies projections from the console and fails on drift', function () {
    $wh = F::warehouse();
    $variant = F::variant();
    $item = F::receive($wh, $variant, '5');

    $this->artisan('inventory:verify')->assertSuccessful();

    DB::table('inv_stock_items')->where('id', $item->id)->update(['on_hand' => 6]);
    $this->artisan('inventory:verify')->assertFailed();
});

it('runs the missed-order catch-up from the console', function () {
    $this->artisan('inventory:reserve-missed-orders')->expectsOutputToContain('0 missed')->assertSuccessful();
});
