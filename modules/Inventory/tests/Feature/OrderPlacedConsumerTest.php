<?php

use Illuminate\Support\Facades\DB;
use Modules\Core\Infrastructure\Outbox\Outbox;
use Modules\Inventory\Application\Actions\ReserveMissedOrders;
use Modules\Inventory\Application\Listeners\ReserveStockForOrder;
use Modules\Inventory\Domain\Models\Reservation;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;
use Modules\Sales\Domain\Events\FakeOrderPlaced;

require_once __DIR__.'/../Support/SalesOrderPlacedStub.php';

beforeEach(function () {
    $this->wh = F::warehouse(['code' => 'W1']);
    $this->variant = F::variant('ORD-1');
    $this->consumer = app(ReserveStockForOrder::class);
    $this->payload = fn (int $orderId = 500, string $qty = '2.0000', array $override = []) => [
        'order_id' => $orderId, 'order_ulid' => '01J9Z', 'number' => 'SO-1', 'status' => 'pending', 'hold_reason' => null,
        'channel_id' => 1, 'customer_id' => 5, 'currency' => 'EUR',
        'lines' => [['line_id' => $orderId * 10, 'line_ulid' => '01J9Y', 'variant_id' => $this->variant->id, 'product_id' => 4, 'sku' => 'ORD-1', 'quantity' => $qty, 'uom' => 'pcs']],
        ...$override,
    ];
    $this->events = fn (string $name) => DB::table('core_outbox_messages')->where('name', $name)->count();
});

it('reserves the lines of a placed order and records the inbox row', function () {
    F::receive($this->wh, $this->variant, '5');

    expect($this->consumer->consume('01J9ZMESSAGE0000000000001', ($this->payload)()))->toBeTrue();

    $reservation = Reservation::query()->sole();
    expect($reservation->source_type)->toBe('sales.order')->and($reservation->source_id)->toBe(500)->and($reservation->source_line_id)->toBe(5000)
        ->and($reservation->quantity)->toBe('2.0000')
        ->and(F::item($this->wh, $this->variant)->reserved)->toBe('2.0000')
        ->and(DB::table('core_inbox')->where('consumer', 'inventory.reserve_for_order')->where('message_id', '01J9ZMESSAGE0000000000001')->count())->toBe(1)
        ->and(($this->events)('inventory.reservation.created'))->toBe(1);
});

it('reserves once when the same message is delivered twice', function () {
    F::receive($this->wh, $this->variant, '5');

    $first = $this->consumer->consume('01J9ZMESSAGE0000000000002', ($this->payload)());
    $second = $this->consumer->consume('01J9ZMESSAGE0000000000002', ($this->payload)());

    expect($first)->toBeTrue()->and($second)->toBeFalse()
        ->and(Reservation::query()->count())->toBe(1)
        ->and(F::item($this->wh, $this->variant)->reserved)->toBe('2.0000')
        ->and(($this->events)('inventory.reservation.created'))->toBe(1);
});

it('does not double reserve when a redelivery carries a new message id for the same order', function () {
    F::receive($this->wh, $this->variant, '5');

    $this->consumer->consume('01J9ZMESSAGE0000000000003', ($this->payload)());
    $this->consumer->consume('01J9ZMESSAGE0000000000004', ($this->payload)());

    expect(Reservation::query()->count())->toBe(1)->and(F::item($this->wh, $this->variant)->reserved)->toBe('2.0000');
});

it('publishes inventory.reservation.failed instead of throwing when stock is short, and still marks the message handled', function () {
    F::receive($this->wh, $this->variant, '1');

    expect($this->consumer->consume('01J9ZMESSAGE0000000000005', ($this->payload)(501, '3')))->toBeTrue();
    expect($this->consumer->consume('01J9ZMESSAGE0000000000005', ($this->payload)(501, '3')))->toBeFalse();

    $event = json_decode(DB::table('core_outbox_messages')->where('name', 'inventory.reservation.failed')->sole()->payload, true)['data'];
    expect($event['source_id'])->toBe(501)->and($event['shortages'][0])->toMatchArray(['line_id' => 5010, 'requested' => '3', 'available' => '1'])
        ->and(Reservation::query()->count())->toBe(0);
});

it('parks malformed payloads without reserving and without retrying forever', function (array $override) {
    F::receive($this->wh, $this->variant, '5');

    expect($this->consumer->consume('01J9ZMESSAGE0000000000006', ($this->payload)(502, '1', $override)))->toBeFalse()
        ->and(Reservation::query()->count())->toBe(0)
        ->and(DB::table('core_inbox')->where('message_id', '01J9ZMESSAGE0000000000006')->count())->toBe(1);
})->with([
    'lines not a list' => [['lines' => 'nope']],
    'string order id' => [['order_id' => 'abc']],
    'bad quantity' => [['lines' => [['line_id' => 1, 'variant_id' => 1, 'quantity' => '-4']]]],
    'missing variant' => [['lines' => [['line_id' => 1, 'quantity' => '1']]]],
]);

it('is wired to the event by name: an order.placed event from any module reserves stock', function () {
    F::receive($this->wh, $this->variant, '5');

    DB::transaction(fn () => app(Outbox::class)->record(new FakeOrderPlaced(($this->payload)(503))));

    expect(Reservation::query()->sole())->source_id->toBe(503)
        ->and(F::item($this->wh, $this->variant)->reserved)->toBe('2.0000');
});

it('catches up orders whose in-process delivery was lost, exactly once', function () {
    F::receive($this->wh, $this->variant, '5');
    // The relay persisted the event but the consumer never ran: simulate by writing the outbox row only.
    $event = new FakeOrderPlaced(($this->payload)(504));
    DB::table('core_outbox_messages')->insert([
        'message_id' => $event->messageId, 'name' => 'sales.order.placed', 'version' => 1, 'aggregate_type' => 'sales.order', 'aggregate_id' => 504,
        'payload' => json_encode(['id' => $event->messageId, 'event' => 'sales.order.placed', 'version' => 1, 'occurred_at' => now()->toAtomString(), 'data' => $event->payload()]),
        'occurred_at' => now()->subMinutes(10), 'available_at' => now(),
    ]);

    expect(app(ReserveMissedOrders::class)->handle())->toBe(1)
        ->and(app(ReserveMissedOrders::class)->handle())->toBe(0)
        ->and(Reservation::query()->count())->toBe(1);
});
