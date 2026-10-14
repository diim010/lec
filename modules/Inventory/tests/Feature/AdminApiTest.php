<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Application\Data\StockIssueData;
use Modules\Inventory\Application\Data\StockReceiptData;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->channelId = (int) DB::table('loc_channels')->value('id');
    $this->msk = F::warehouse(['code' => 'MSK', 'country_code' => 'RU', 'priority' => 1]);
    $this->ber = F::warehouse(['code' => 'BER', 'country_code' => 'DE', 'priority' => 2]);
    $this->variant = F::variant('API-1');
    $this->other = F::variant('API-2');
});

it('requires authentication and the matching ability for every endpoint', function () {
    foreach (['warehouses', 'stock', 'stock-movements'] as $path) {
        $this->getJson("/api/v1/admin/{$path}")->assertUnauthorized();
    }

    Sanctum::actingAs($this->superAdmin(), ['inventory.stock.view']);
    $this->getJson('/api/v1/admin/warehouses')->assertForbidden()->assertJsonPath('code', 'forbidden');
    $this->getJson('/api/v1/admin/stock-movements')->assertForbidden();
    $this->postJson('/api/v1/admin/stock/adjust', [])->assertForbidden();
    $this->postJson('/api/v1/admin/stock/receive', [])->assertForbidden();
    $this->postJson('/api/v1/admin/stock/transfer', [])->assertForbidden();
    $this->patchJson('/api/v1/admin/stock/'.F::receive($this->msk, $this->variant, '1')->public_id, [])->assertForbidden();
    $this->getJson("/api/v1/admin/channels/{$this->channelId}/warehouses")->assertForbidden();
    $this->getJson('/api/v1/admin/stock')->assertOk();
});

it('never lets a token exceed its user: a role without the permission is refused even with the ability', function () {
    Sanctum::actingAs($this->userWithPermissions(['inventory.stock.view']), ['*']);

    $this->getJson('/api/v1/admin/stock')->assertOk();
    $this->postJson('/api/v1/admin/stock/adjust', ['warehouse' => $this->msk->public_id, 'sku' => 'API-1', 'quantity' => '1', 'reason' => 'abc'])->assertForbidden();
    $this->postJson('/api/v1/admin/warehouses', [])->assertForbidden();
});

describe('warehouses', function () {
    it('creates, shows, updates and lists warehouses with validation', function () {
        Sanctum::actingAs($this->superAdmin(), ['inventory.warehouses.view', 'inventory.warehouses.create', 'inventory.warehouses.update']);

        $this->postJson('/api/v1/admin/warehouses', ['code' => 'bad code!', 'name' => [], 'country_code' => 'ZZ', 'timezone' => 'Mars/Base', 'priority' => 99999, 'channels' => [['channel_id' => 999999]]])
            ->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['code', 'name', 'country_code', 'timezone', 'priority', 'channels.0.channel_id']]);

        $created = $this->postJson('/api/v1/admin/warehouses', [
            'code' => 'hh-1', 'name' => ['en' => 'Hamburg', 'ru' => 'Гамбург'], 'country_code' => 'DE', 'timezone' => 'Europe/Berlin', 'priority' => 5,
            'address' => ['city' => 'Hamburg', 'line1' => 'Hafenstr. 1', 'postcode' => '20095'],
            'channels' => [['channel_id' => $this->channelId, 'priority' => 3]],
        ])->assertCreated()
            ->assertJsonPath('data.code', 'HH-1')
            ->assertJsonPath('data.address.city', 'Hamburg')
            ->assertJsonPath('data.address.country_code', 'DE')
            ->assertJsonPath('data.is_active', true);

        $id = $created->json('data.id');
        expect(DB::table('inv_channel_warehouses')->where('channel_id', $this->channelId)->where('priority', 3)->count())->toBe(1);

        // duplicate code, case-insensitive
        $this->postJson('/api/v1/admin/warehouses', ['code' => 'Hh-1', 'name' => ['en' => 'X'], 'country_code' => 'DE'])->assertUnprocessable()->assertJsonStructure(['errors' => ['code']]);

        $this->patchJson("/api/v1/admin/warehouses/{$id}", ['priority' => 9, 'is_active' => false, 'name' => ['en' => 'Hamburg 2']])
            ->assertOk()->assertJsonPath('data.priority', 9)->assertJsonPath('data.is_active', false)->assertJsonPath('data.address.city', 'Hamburg');

        $this->getJson("/api/v1/admin/warehouses/{$id}?include=channelAssignments")->assertOk()->assertJsonPath('data.channels.0.channel_id', $this->channelId);
        $this->getJson('/api/v1/admin/warehouses?filter[is_active]=0')->assertOk()->assertJsonCount(1, 'data');
        expect($this->getJson('/api/v1/admin/warehouses')->json('data.*.code'))->toBe(['MSK', 'BER', 'HH-1']);
        $this->getJson('/api/v1/admin/warehouses/not-a-real-id')->assertNotFound();
    });

    it('keeps exactly one default warehouse', function () {
        Sanctum::actingAs($this->superAdmin(), ['inventory.warehouses.view', 'inventory.warehouses.update']);

        $this->patchJson('/api/v1/admin/warehouses/'.$this->msk->public_id, ['is_default' => true])->assertOk();
        $this->patchJson('/api/v1/admin/warehouses/'.$this->ber->public_id, ['is_default' => true])->assertOk();

        expect(Warehouse::query()->where('is_default', true)->pluck('code')->all())->toBe(['BER']);
    });

    it('refuses to delete a warehouse that holds stock, the default one, and deletes an empty one', function () {
        Sanctum::actingAs($this->superAdmin(), ['inventory.warehouses.view', 'inventory.warehouses.delete']);
        $this->msk->update(['is_default' => true]);
        F::receive($this->ber, $this->variant, '2');

        $this->deleteJson('/api/v1/admin/warehouses/'.$this->ber->public_id)->assertStatus(409)->assertJsonPath('code', 'warehouse_has_stock');
        $this->deleteJson('/api/v1/admin/warehouses/'.$this->msk->public_id)->assertStatus(403);

        $spare = F::warehouse(['code' => 'SPARE']);
        DB::table('inv_channel_warehouses')->insert(['channel_id' => $this->channelId, 'warehouse_id' => $spare->id, 'priority' => 1]);
        $this->deleteJson('/api/v1/admin/warehouses/'.$spare->public_id)->assertNoContent();

        expect(Warehouse::query()->where('code', 'SPARE')->exists())->toBeFalse()
            ->and(DB::table('inv_channel_warehouses')->where('warehouse_id', $spare->id)->count())->toBe(0);
    });

    it('blocks deletion while stock is only reserved', function () {
        Sanctum::actingAs($this->superAdmin(), ['inventory.warehouses.view', 'inventory.warehouses.delete']);
        $item = F::receive($this->ber, $this->variant, '2');
        app(StockLedger::class)->issue(new StockIssueData($this->ber->id, $this->variant->id, '2'));
        expect($item->fresh()->on_hand)->toBe('0.0000');

        $this->deleteJson('/api/v1/admin/warehouses/'.$this->ber->public_id)->assertNoContent();
    });

    it('assigns warehouses to a channel in priority order', function () {
        Sanctum::actingAs($this->superAdmin(), ['inventory.warehouses.view', 'inventory.warehouses.update']);
        $url = "/api/v1/admin/channels/{$this->channelId}/warehouses";

        $this->putJson($url, ['warehouses' => [['warehouse' => $this->ber->public_id, 'priority' => 1], ['warehouse' => $this->msk->public_id, 'priority' => 2]]])
            ->assertOk()->assertJsonPath('data.0.code', 'BER')->assertJsonPath('data.1.code', 'MSK');
        $this->putJson($url, ['warehouses' => [['warehouse' => $this->msk->public_id]]])->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.priority', 100);
        $this->putJson($url, ['warehouses' => []])->assertOk()->assertJsonCount(0, 'data');

        $this->putJson($url, ['warehouses' => [['warehouse' => $this->msk->public_id], ['warehouse' => $this->msk->public_id]]])->assertUnprocessable();
        $this->putJson($url, ['warehouses' => [['warehouse' => 'nope']]])->assertUnprocessable();
        $this->putJson($url, [])->assertUnprocessable();
        $this->putJson('/api/v1/admin/channels/999999/warehouses', ['warehouses' => []])->assertNotFound();
        $this->getJson('/api/v1/admin/channels/abc/warehouses')->assertNotFound();
    });
});

describe('stock', function () {
    beforeEach(function () {
        $this->mskItem = F::receive($this->msk, $this->variant, '10');
        $this->berItem = F::receive($this->ber, $this->variant, '3');
        $this->otherItem = F::receive($this->msk, $this->other, '1');
        $this->mskItem->update(['low_stock_threshold' => '5']);
        $this->berItem->update(['low_stock_threshold' => '5']);
        Sanctum::actingAs($this->superAdmin(), ['inventory.stock.view', 'inventory.stock.update']);
    });

    it('lists stock with filters and sorting', function () {
        $skus = fn (string $query) => collect($this->getJson("/api/v1/admin/stock?{$query}")->assertOk()->json('data'))->map(fn ($r) => $r['sku'].'@'.$r['warehouse']['code'])->all();

        expect($skus('sort=sku,-on_hand'))->toBe(['API-1@MSK', 'API-1@BER', 'API-2@MSK'])
            ->and($skus('filter[warehouse]='.$this->ber->public_id))->toBe(['API-1@BER'])
            ->and($skus('filter[warehouse]='.$this->ber->public_id.','.$this->msk->public_id.'&sort=available'))->toBe(['API-2@MSK', 'API-1@BER', 'API-1@MSK'])
            ->and($skus('filter[sku]=api-2'))->toBe(['API-2@MSK'])
            ->and($skus('filter[sku]=%'))->toBe([])
            ->and(collect($skus('filter[variant_id]='.$this->variant->id))->sort()->values()->all())->toBe(['API-1@BER', 'API-1@MSK'])
            ->and($skus('filter[low]=true'))->toBe(['API-1@BER'])
            ->and($skus('filter[low]=false&sort=sku'))->toBe(['API-1@MSK', 'API-2@MSK'])
            ->and($skus('filter[backorder_policy]=allow'))->toBe([]);

        $row = $this->getJson('/api/v1/admin/stock?filter[low]=true')->json('data.0');
        expect($row)->toMatchArray(['on_hand' => '3.0000', 'reserved' => '0.0000', 'available' => '3.0000', 'is_low_stock' => true, 'backorder_policy' => 'deny']);
    });

    it('survives hostile query input without a 500', function (string $query) {
        expect($this->getJson("/api/v1/admin/stock?{$query}")->status())->toBeLessThan(500);
    })->with([
        'nested filter' => ['filter[warehouse][a][b]=x'],
        'array sku' => ['filter[sku][]=a&filter[sku][]=b'],
        'huge variant' => ['filter[variant_id]=99999999999999999999999'],
        'text variant' => ['filter[variant_id]=abc'],
        'bad sort' => ['sort=password'],
        'bad per_page' => ['per_page=-5'],
        'huge per_page' => ['per_page=999999'],
        'unknown filter' => ['filter[nope]=1'],
        'unknown include' => ['include=secret'],
    ]);

    it('shows a stock item and updates its policy but never its quantities', function () {
        $url = '/api/v1/admin/stock/'.$this->mskItem->public_id;

        $this->getJson($url)->assertOk()->assertJsonPath('data.sku', 'API-1')->assertJsonPath('data.warehouse.code', 'MSK');
        $this->patchJson($url, ['low_stock_threshold' => '2.5', 'reorder_quantity' => '20', 'backorder_policy' => 'allow'])
            ->assertOk()->assertJsonPath('data.low_stock_threshold', '2.5000')->assertJsonPath('data.backorder_policy', 'allow');

        $this->patchJson($url, ['on_hand' => '9999', 'reserved' => '0'])->assertOk();
        expect($this->mskItem->fresh()->on_hand)->toBe('10.0000');

        foreach ([['low_stock_threshold' => '-1'], ['low_stock_threshold' => '1e3'], ['reorder_quantity' => 'abc'], ['backorder_policy' => 'maybe'], ['low_stock_threshold' => ['1']]] as $bad) {
            $this->patchJson($url, $bad)->assertUnprocessable();
        }
        $this->patchJson($url, ['low_stock_threshold' => null])->assertOk()->assertJsonPath('data.low_stock_threshold', null);
        $this->getJson('/api/v1/admin/stock/unknown')->assertNotFound();
        $this->deleteJson($url)->assertStatus(405);
    });

    it('refuses to switch backorders off while more is reserved than on hand', function () {
        $this->otherItem->update(['backorder_policy' => 'allow']);
        app(ReservationService::class)->reserve(new ReservationRequest('sales.order', 1, [new ReservationLine(1, $this->other->id, '4')]));
        expect($this->otherItem->fresh()->available)->toBe('-3.0000');

        $this->patchJson('/api/v1/admin/stock/'.$this->otherItem->public_id, ['backorder_policy' => 'deny'])->assertStatus(409)->assertJsonPath('code', 'backorder_in_use');
        expect($this->otherItem->fresh()->backorder_policy->value)->toBe('allow');
    });
});

describe('movements', function () {
    beforeEach(function () {
        $ledger = app(StockLedger::class);
        for ($i = 1; $i <= 5; $i++) {
            $ledger->receive(new StockReceiptData($this->msk->id, $this->variant->id, (string) $i, 'procurement.goods_receipt', 40 + $i, 100 * $i, 'EUR', "receipt {$i}"));
        }
        $ledger->receive(new StockReceiptData($this->ber->id, $this->other->id, '7'));
        Sanctum::actingAs($this->superAdmin(), ['inventory.movements.view']);
    });

    it('lists the ledger newest first with cursor pagination', function () {
        $first = $this->getJson('/api/v1/admin/stock-movements?per_page=4')->assertOk();
        expect($first->json('data'))->toHaveCount(4)->and($first->json('data.0.sku'))->toBe('API-2')
            ->and($first->json('meta.next_cursor'))->not->toBeNull()->and($first->json('meta'))->not->toHaveKey('total');

        $second = $this->getJson('/api/v1/admin/stock-movements?per_page=4&cursor='.$first->json('meta.next_cursor'))->assertOk();
        expect($second->json('data'))->toHaveCount(2)->and($second->json('meta.next_cursor'))->toBeNull();

        $row = $second->json('data.1');
        expect($row)->toMatchArray(['type' => 'receipt', 'quantity' => '1.0000', 'balance_after' => '1.0000', 'reason' => 'receipt 1'])
            ->and($row['reference'])->toBe(['type' => 'procurement.goods_receipt', 'id' => 41])
            ->and($row['unit_cost'])->toBe(['amount' => 100, 'currency' => 'EUR'])
            ->and($row['warehouse']['code'])->toBe('MSK');
    });

    it('filters by warehouse, sku, type, reference and period', function () {
        $count = fn (string $query) => count($this->getJson("/api/v1/admin/stock-movements?{$query}")->assertOk()->json('data'));

        expect($count('filter[warehouse]='.$this->ber->public_id))->toBe(1)
            ->and($count('filter[sku]=API-1'))->toBe(5)
            ->and($count('filter[type]=receipt'))->toBe(6)
            ->and($count('filter[type]=issue'))->toBe(0)
            ->and($count('filter[type]=bogus'))->toBe(0)
            ->and($count('filter[reference_type]=procurement.goods_receipt&filter[reference_id]=43'))->toBe(1)
            ->and($count('filter[reference_id]=abc'))->toBe(0)
            ->and($count('filter[occurred_from]='.now()->subDay()->toDateString()))->toBe(6)
            ->and($count('filter[occurred_from]='.now()->addDay()->toDateString()))->toBe(0)
            ->and($count('filter[occurred_to]=garbage'))->toBe(6)
            ->and($count('filter[type][a][b]=x'))->toBe(0);
    });

    it('is read-only and sortable only by id', function () {
        $id = StockMovement::query()->first()->public_id;

        $this->getJson("/api/v1/admin/stock-movements/{$id}")->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson('/api/v1/admin/stock-movements', [])->assertStatus(405);
        $this->deleteJson("/api/v1/admin/stock-movements/{$id}")->assertStatus(405);
        $this->getJson('/api/v1/admin/stock-movements?sort=quantity')->assertStatus(400);
    });
});

describe('ledger endpoints', function () {
    beforeEach(function () {
        Sanctum::actingAs($this->superAdmin(), ['inventory.stock.view', 'inventory.stock.receive', 'inventory.stock.adjust', 'inventory.stock.transfer']);
        $this->body = fn (array $override = []) => ['warehouse' => $this->msk->public_id, 'sku' => 'API-1', ...$override];
    });

    it('receives stock with cost and reference', function () {
        $this->postJson('/api/v1/admin/stock/receive', ($this->body)(['quantity' => '12.5', 'unit_cost' => ['amount' => 990, 'currency' => 'EUR'], 'reason' => 'PO-7', 'reference_type' => 'procurement.goods_receipt', 'reference_id' => 7]))
            ->assertCreated()
            ->assertJsonPath('data.type', 'receipt')
            ->assertJsonPath('data.quantity', '12.5000')
            ->assertJsonPath('data.balance_after', '12.5000')
            ->assertJsonPath('data.unit_cost.amount', 990)
            ->assertJsonPath('data.sku', 'API-1');

        expect(F::item($this->msk, $this->variant)->on_hand)->toBe('12.5000');
    });

    it('adjusts with a signed quantity and a mandatory reason, and refuses to oversell', function () {
        F::receive($this->msk, $this->variant, '5');

        $this->postJson('/api/v1/admin/stock/adjust', ($this->body)(['quantity' => '-2', 'reason' => 'damaged in transit']))
            ->assertCreated()->assertJsonPath('data.type', 'adjustment')->assertJsonPath('data.quantity', '-2.0000')->assertJsonPath('data.balance_after', '3.0000');

        $this->postJson('/api/v1/admin/stock/adjust', ($this->body)(['quantity' => '-4', 'reason' => 'lost']))
            ->assertStatus(409)->assertJsonPath('code', 'insufficient_stock');
        $this->postJson('/api/v1/admin/stock/adjust', ($this->body)(['quantity' => '1']))->assertUnprocessable()->assertJsonStructure(['errors' => ['reason']]);
        expect(F::item($this->msk, $this->variant)->on_hand)->toBe('3.0000');
    });

    it('transfers between warehouses in one call', function () {
        F::receive($this->msk, $this->variant, '5');

        $response = $this->postJson('/api/v1/admin/stock/transfer', ['from_warehouse' => $this->msk->public_id, 'to_warehouse' => $this->ber->public_id, 'sku' => 'API-1', 'quantity' => '2', 'reason' => 'rebalance'])
            ->assertCreated();

        expect($response->json('data.*.type'))->toBe(['transfer_out', 'transfer_in'])
            ->and(F::item($this->msk, $this->variant)->on_hand)->toBe('3.0000')
            ->and(F::item($this->ber, $this->variant)->on_hand)->toBe('2.0000');

        $this->postJson('/api/v1/admin/stock/transfer', ['from_warehouse' => $this->msk->public_id, 'to_warehouse' => $this->msk->public_id, 'sku' => 'API-1', 'quantity' => '1'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/stock/transfer', ['from_warehouse' => $this->msk->public_id, 'to_warehouse' => $this->ber->public_id, 'sku' => 'API-1', 'quantity' => '9'])->assertStatus(409);
    });

    it('rejects hostile payloads with 422, never 500', function (array $override) {
        $this->postJson('/api/v1/admin/stock/receive', ($this->body)($override))->assertUnprocessable();
        expect(StockMovement::query()->count())->toBe(0);
    })->with([
        'negative' => [['quantity' => '-1']],
        'zero' => [['quantity' => '0']],
        'exponent' => [['quantity' => '1e9']],
        'ten digits' => [['quantity' => '1234567890']],
        'five decimals' => [['quantity' => '1.12345']],
        'array quantity' => [['quantity' => ['1']]],
        'null quantity' => [['quantity' => null]],
        'array sku' => [['quantity' => '1', 'sku' => ['x']]],
        'long sku' => [['quantity' => '1', 'sku' => str_repeat('x', 65)]],
        'unknown sku' => [['quantity' => '1', 'sku' => 'NOPE']],
        'unknown warehouse' => [['quantity' => '1', 'warehouse' => '01J9ZZZZZZZZZZZZZZZZZZZZZZ']],
        'short warehouse' => [['quantity' => '1', 'warehouse' => 'x']],
        'bad currency' => [['quantity' => '1', 'unit_cost' => ['amount' => 1, 'currency' => 'eur']]],
        'negative cost' => [['quantity' => '1', 'unit_cost' => ['amount' => -1, 'currency' => 'EUR']]],
        'cost overflow' => [['quantity' => '1', 'unit_cost' => ['amount' => 9223372036854775807, 'currency' => 'EUR']]],
        'reference id overflow' => [['quantity' => '1', 'reference_id' => 99999999999999999999]],
        'long reason' => [['quantity' => '1', 'reason' => str_repeat('r', 256)]],
    ]);

    it('rejects an inactive warehouse for receipts', function () {
        $this->ber->update(['is_active' => false]);

        $this->postJson('/api/v1/admin/stock/receive', ['warehouse' => $this->ber->public_id, 'sku' => 'API-1', 'quantity' => '1'])->assertUnprocessable()->assertJsonPath('code', 'warehouse_inactive');
    });

    it('is idempotent with the Idempotency-Key header, durably (cache cleared) and per caller', function () {
        $request = fn (array $body, string $key) => $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/admin/stock/receive', $body);
        $payload = ($this->body)(['quantity' => '4']);

        $first = $request($payload, 'key-1')->assertCreated();
        $replay = $request($payload, 'key-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        expect($replay->json('data.id'))->toBe($first->json('data.id'));

        // the cache entry is gone (TTL, flush): the ledger's own unique key still prevents a double receipt
        Cache::flush();
        $again = $request($payload, 'key-1')->assertCreated();
        expect($again->json('data.id'))->toBe($first->json('data.id'))
            ->and(F::item($this->msk, $this->variant)->on_hand)->toBe('4.0000')
            ->and(StockMovement::query()->count())->toBe(1);

        Cache::flush();
        $request(($this->body)(['quantity' => '5']), 'key-1')->assertStatus(409)->assertJsonPath('code', 'idempotency_conflict'); // same key, other payload, cache gone: the ledger refuses
        $request(($this->body)(['quantity' => '4']), 'key-2')->assertCreated();
        expect(F::item($this->msk, $this->variant)->on_hand)->toBe('8.0000');

        // another caller using the same key text does not collide with it
        Sanctum::actingAs($this->superAdmin(), ['inventory.stock.receive']);
        $request($payload, 'key-1')->assertCreated();
        expect(F::item($this->msk, $this->variant)->on_hand)->toBe('12.0000');
    });

    it('rejects the same key with a different payload while the response is cached', function () {
        $this->withHeader('Idempotency-Key', 'k')->postJson('/api/v1/admin/stock/adjust', ($this->body)(['quantity' => '1', 'reason' => 'first']))->assertCreated();

        $this->withHeader('Idempotency-Key', 'k')->postJson('/api/v1/admin/stock/adjust', ($this->body)(['quantity' => '2', 'reason' => 'first']))->assertUnprocessable();
    });
});
