<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Tests\Support\PricingFixtures as F;

const ALL_PRICING_ABILITIES = [
    'pricing.price_lists.view', 'pricing.price_lists.create', 'pricing.price_lists.update', 'pricing.price_lists.delete',
    'pricing.prices.view', 'pricing.prices.create', 'pricing.prices.update', 'pricing.prices.delete',
    'pricing.rules.view', 'pricing.rules.create', 'pricing.rules.update', 'pricing.rules.delete',
];

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->variant = F::variant('API-1');
});

describe('authentication and abilities', function () {
    it('requires authentication and the matching ability', function () {
        $this->getJson('/api/v1/admin/price-lists')->assertUnauthorized();
        $this->postJson('/api/v1/admin/pricing/resolve', [])->assertUnauthorized();

        Sanctum::actingAs($this->superAdmin(), ['pricing.price_lists.view']);
        $this->getJson('/api/v1/admin/price-lists')->assertOk();
        $this->getJson('/api/v1/admin/price-rules')->assertForbidden()->assertJsonPath('code', 'forbidden');
        $this->postJson('/api/v1/admin/price-lists', [])->assertForbidden();
    });

    it('never exceeds the permissions of the user behind the token', function () {
        Sanctum::actingAs($this->userWithPermissions(['pricing.prices.view']), ALL_PRICING_ABILITIES);

        $list = F::list('retail-rub');
        $this->getJson("/api/v1/admin/price-lists/{$list->public_id}/prices")->assertOk();
        $this->getJson('/api/v1/admin/price-lists')->assertForbidden();
        $this->putJson("/api/v1/admin/price-lists/{$list->public_id}/prices", ['prices' => []])->assertForbidden();
    });

    it('requires both create and update for bulk upserts', function () {
        $list = F::list('retail-rub');

        Sanctum::actingAs($this->superAdmin(), ['pricing.prices.create']);
        $this->putJson("/api/v1/admin/price-lists/{$list->public_id}/prices", ['prices' => [['variant_id' => $this->variant->public_id, 'amount' => 100]]])->assertForbidden();
    });
});

describe('price lists', function () {
    beforeEach(fn () => Sanctum::actingAs($this->superAdmin(), ALL_PRICING_ABILITIES));

    it('creates, shows, updates, filters and deletes a price list', function () {
        $id = $this->postJson('/api/v1/admin/price-lists', [
            'code' => 'wholesale-eur', 'name' => ['en' => 'Wholesale EUR', 'ru' => 'Опт EUR'], 'type' => 'wholesale',
            'currency' => 'EUR', 'tax_mode' => 'exclusive', 'priority' => 5,
        ])->assertCreated()
            ->assertJsonPath('data.code', 'wholesale-eur')
            ->assertJsonPath('data.currency', 'EUR')
            ->assertJsonPath('data.type', 'wholesale')
            ->assertJsonPath('data.tax_mode', 'exclusive')
            ->assertJsonPath('data.name.ru', 'Опт EUR')
            ->json('data.id');

        $this->getJson("/api/v1/admin/price-lists/{$id}")->assertOk()->assertJsonPath('data.priority', 5);
        $this->getJson('/api/v1/admin/price-lists?filter[type]=wholesale')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/price-lists?filter[currency]=RUB')->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson("/api/v1/admin/price-lists/{$id}", ['is_active' => false, 'priority' => -3])->assertOk()->assertJsonPath('data.is_active', false);
        $this->deleteJson("/api/v1/admin/price-lists/{$id}")->assertNoContent();
        $this->getJson("/api/v1/admin/price-lists/{$id}")->assertNotFound();
    });

    it('validates input without server errors', function () {
        $base = ['code' => 'ok', 'name' => ['en' => 'x'], 'type' => 'retail', 'currency' => 'RUB', 'tax_mode' => 'inclusive'];

        $this->postJson('/api/v1/admin/price-lists', [...$base, 'code' => 'Bad Code!'])->assertUnprocessable()->assertJsonStructure(['errors' => ['code']]);
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'currency' => 'XXX'])->assertUnprocessable()->assertJsonStructure(['errors' => ['currency']]);
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'type' => 'nope'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'priority' => 999999])->assertUnprocessable();
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'name' => 'plain'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'parent_id' => ['x']])->assertUnprocessable();
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'conversion' => 'abc'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'conversion' => ['markup_percent' => '99999']])->assertUnprocessable();
        $this->postJson('/api/v1/admin/price-lists', [...$base, 'valid_from' => '2026-02-01', 'valid_to' => '2026-01-01'])->assertUnprocessable();

        $this->postJson('/api/v1/admin/price-lists', $base)->assertCreated();
        $this->postJson('/api/v1/admin/price-lists', $base)->assertUnprocessable()->assertJsonStructure(['errors' => ['code']]);
    });

    it('enforces parent and conversion rules', function () {
        $rub = F::list('retail-rub');
        $eur = F::list('retail-eur', 'EUR');
        $base = ['name' => ['en' => 'x'], 'type' => 'retail', 'tax_mode' => 'inclusive'];

        $this->postJson('/api/v1/admin/price-lists', [...$base, 'code' => 'child-eur', 'currency' => 'EUR', 'parent_id' => $rub->public_id])
            ->assertUnprocessable()->assertJsonPath('code', 'price-list-parent-currency');

        $this->postJson('/api/v1/admin/price-lists', [...$base, 'code' => 'auto-eur', 'currency' => 'EUR', 'auto_convert' => true])
            ->assertUnprocessable()->assertJsonPath('code', 'price-list-conversion-source');

        $this->postJson('/api/v1/admin/price-lists', [...$base, 'code' => 'same-ccy', 'currency' => 'RUB', 'auto_convert' => true, 'conversion' => ['source_price_list_id' => $rub->public_id]])
            ->assertUnprocessable()->assertJsonPath('code', 'price-list-conversion-source');

        $this->postJson('/api/v1/admin/price-lists', [
            ...$base, 'code' => 'auto-eur', 'currency' => 'EUR', 'auto_convert' => true,
            'conversion' => ['source_price_list_id' => $rub->public_id, 'markup_percent' => '2.5', 'rounding' => ['strategy' => 'ending', 'ending' => 99]],
        ])->assertCreated()
            ->assertJsonPath('data.conversion.source_price_list_id', $rub->public_id)
            ->assertJsonPath('data.conversion.rounding.ending', 99);

        $child = $this->postJson('/api/v1/admin/price-lists', [...$base, 'code' => 'child-rub', 'currency' => 'RUB', 'parent_id' => $rub->public_id])
            ->assertCreated()->assertJsonPath('data.parent.code', 'retail-rub')->json('data.id');

        $this->patchJson("/api/v1/admin/price-lists/{$rub->public_id}", ['parent_id' => $child])->assertUnprocessable()->assertJsonPath('code', 'price-list-cycle');
        $this->patchJson("/api/v1/admin/price-lists/{$eur->public_id}", ['conversion' => ['source_price_list_id' => $eur->public_id]])->assertUnprocessable();
    });

    it('freezes the currency of lists with prices and protects referenced lists from deletion', function () {
        $rub = F::list('retail-rub');
        F::price($rub, $this->variant, 1000);
        $child = F::list('child-rub', attributes: ['parent_id' => $rub->id]);
        $eur = F::list('auto-eur', 'EUR', ['auto_convert' => true, 'conversion' => ['source_price_list_id' => $child->id]]);

        $this->patchJson("/api/v1/admin/price-lists/{$rub->public_id}", ['currency' => 'EUR'])->assertStatus(409)->assertJsonPath('code', 'price-list-currency-locked');
        $this->deleteJson("/api/v1/admin/price-lists/{$rub->public_id}")->assertStatus(409)->assertJsonPath('code', 'price-list-in-use');
        $this->deleteJson("/api/v1/admin/price-lists/{$child->public_id}")->assertStatus(409)->assertJsonPath('code', 'price-list-in-use');

        $eur->delete();
        $this->deleteJson("/api/v1/admin/price-lists/{$child->public_id}")->assertNoContent();
        $this->deleteJson("/api/v1/admin/price-lists/{$rub->public_id}")->assertNoContent();
        expect(PriceList::query()->count())->toBe(0);
    });

    it('includes assignments on request', function () {
        $list = F::list('retail-rub');
        F::assign($list, ['customer_group_id' => 7], 3);

        $this->getJson("/api/v1/admin/price-lists/{$list->public_id}?include=assignments")->assertOk()->assertJsonPath('data.assignments.0.customer_group_id', 7);
        $this->getJson('/api/v1/admin/price-lists?include=secrets')->assertStatus(400);
    });
});

describe('prices', function () {
    beforeEach(function () {
        Sanctum::actingAs($this->superAdmin(), ALL_PRICING_ABILITIES);
        $this->list = F::list('retail-rub');
        $this->url = "/api/v1/admin/price-lists/{$this->list->public_id}/prices";
        $this->second = F::variant('API-2');
    });

    it('bulk upserts many tiers and currencies-per-list rows idempotently', function () {
        $payload = ['prices' => [
            ['variant_id' => $this->variant->public_id, 'amount' => 100000, 'compare_at_amount' => 120000],
            ['variant_id' => $this->variant->public_id, 'min_quantity' => '10', 'amount' => 90000],
            ['variant_id' => $this->second->public_id, 'min_quantity' => '1', 'amount' => 55000],
        ]];

        $this->putJson($this->url, $payload)->assertOk()->assertJsonPath('data.created', 3)->assertJsonPath('data.updated', 0);
        $this->putJson($this->url, $payload)->assertOk()->assertJsonPath('data.created', 0)->assertJsonPath('data.updated', 3);
        $payload['prices'][0]['amount'] = 99900;
        $this->putJson($this->url, $payload)->assertOk()->assertJsonPath('data.updated', 3);

        expect(Price::query()->count())->toBe(3);
        $first = Price::query()->where('variant_id', $this->variant->id)->where('min_quantity', 1)->firstOrFail();
        expect($first->price->minor)->toBe(99900)->and($first->price->currency)->toBe('RUB')->and($first->compare_at->minor)->toBe(120000);
    });

    it('is all-or-nothing and reports the offending input', function () {
        $good = ['variant_id' => $this->variant->public_id, 'amount' => 100];

        $this->putJson($this->url, ['prices' => [$good, ['variant_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'amount' => 100]]])
            ->assertUnprocessable()->assertJsonPath('code', 'price-variant-missing');
        $this->putJson($this->url, ['prices' => [$good, $good]])->assertUnprocessable()->assertJsonPath('code', 'price-duplicate-row');
        $this->putJson($this->url, ['prices' => [$good, [...$good, 'valid_from' => '2030-01-01', 'valid_to' => '2031-01-01'], [...$good, 'valid_from' => '2030-06-01']]])
            ->assertStatus(409)->assertJsonPath('code', 'price-overlap');

        expect(Price::query()->count())->toBe(0);
    });

    it('rejects hostile payloads with 422', function () {
        $good = ['variant_id' => $this->variant->public_id, 'amount' => 100];

        foreach ([
            ['prices' => 'x'],
            ['prices' => []],
            ['prices' => [[...$good, 'amount' => -1]]],
            ['prices' => [[...$good, 'amount' => 1.5]]],
            ['prices' => [[...$good, 'amount' => '1e3']]],
            ['prices' => [[...$good, 'amount' => '9223372036854775807']]],
            ['prices' => [[...$good, 'min_quantity' => 'abc']]],
            ['prices' => [[...$good, 'min_quantity' => '0']]],
            ['prices' => [[...$good, 'variant_id' => ['x']]]],
            ['prices' => [[...$good, 'extra' => 1]]],
            ['prices' => [[...$good, 'valid_from' => 'tomorrow-ish']]],
            ['prices' => array_fill(0, 1001, $good)],
        ] as $body) {
            $this->putJson($this->url, $body)->assertUnprocessable();
        }
    });

    it('lists, filters, shows, updates and deletes single prices', function () {
        $this->putJson($this->url, ['prices' => [
            ['variant_id' => $this->variant->public_id, 'amount' => 100000],
            ['variant_id' => $this->variant->public_id, 'min_quantity' => '5', 'amount' => 90000],
            ['variant_id' => $this->second->public_id, 'amount' => 70000],
        ]])->assertOk();

        $this->getJson($this->url)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.variant.sku', 'API-1')->assertJsonPath('data.0.amount.amount', '100000');
        $this->getJson($this->url.'?filter[sku]=api-2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.variant.sku', 'API-2');
        $this->getJson($this->url.'?filter[sku]=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->url.'?filter[variant]='.$this->variant->public_id)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->url.'?per_page=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonStructure(['meta' => ['next_cursor']]);

        $id = $this->getJson($this->url.'?filter[sku]=api-2')->json('data.0.id');
        $this->getJson("{$this->url}/{$id}")->assertOk()->assertJsonPath('data.min_quantity', '1');
        $this->patchJson("{$this->url}/{$id}", ['amount' => 71000, 'compare_at_amount' => 80000])->assertOk()->assertJsonPath('data.amount.amount', '71000')->assertJsonPath('data.compare_at_amount.amount', '80000');
        $this->patchJson("{$this->url}/{$id}", ['variant_id' => $this->variant->public_id])->assertUnprocessable();
        $this->deleteJson("{$this->url}/{$id}")->assertNoContent();
        $this->getJson("{$this->url}/{$id}")->assertNotFound();
    });

    it('creates a single price and blocks overlapping tiers with 409', function () {
        $body = ['variant_id' => $this->variant->public_id, 'amount' => 1000, 'min_quantity' => '2'];

        $this->postJson($this->url, $body)->assertCreated()->assertJsonPath('data.currency', 'RUB');
        $this->postJson($this->url, $body)->assertStatus(409)->assertJsonPath('code', 'price-overlap');
        $this->postJson($this->url, [...$body, 'variant_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertUnprocessable()->assertJsonPath('code', 'price-variant-missing');
        $this->postJson($this->url, [...$body, 'min_quantity' => '3', 'valid_from' => '2030-01-01', 'valid_to' => '2029-01-01'])->assertUnprocessable();
    });

    it('scopes prices to their list', function () {
        $other = F::list('other-rub');
        $price = F::price($other, $this->variant, 500);

        $this->getJson("{$this->url}/{$price->public_id}")->assertNotFound();
        $this->getJson("/api/v1/admin/price-lists/unknown/prices")->assertNotFound();
        $this->deleteJson("{$this->url}/{$price->public_id}")->assertNotFound();
    });
});

describe('assignments', function () {
    beforeEach(function () {
        Sanctum::actingAs($this->superAdmin(), ALL_PRICING_ABILITIES);
        $this->list = F::list('wholesale-rub');
        $this->url = "/api/v1/admin/price-lists/{$this->list->public_id}/assignments";
    });

    it('assigns a list to a scope idempotently and unassigns it', function () {
        $group = DB::table('cust_customer_groups')->insertGetId(['public_id' => (string) Str::ulid(), 'code' => 'vip', 'name' => json_encode(['en' => 'VIP']), 'created_at' => now(), 'updated_at' => now()]);

        $id = $this->postJson($this->url, ['customer_group_id' => $group, 'priority' => 5])->assertCreated()->assertJsonPath('data.customer_group_id', $group)->json('data.id');
        $this->postJson($this->url, ['customer_group_id' => $group, 'priority' => 9])->assertCreated()->assertJsonPath('data.id', $id)->assertJsonPath('data.priority', 9);
        $this->postJson($this->url, ['company_id' => 12])->assertCreated();

        expect(PriceListAssignment::query()->count())->toBe(2);
        $this->getJson($this->url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.priority', 9);
        $this->patchJson("{$this->url}/{$id}", ['priority' => 1])->assertOk()->assertJsonPath('data.priority', 1);
        $this->deleteJson("{$this->url}/{$id}")->assertNoContent();
        expect(PriceListAssignment::query()->count())->toBe(1);
    });

    it('requires a scope that exists', function () {
        $this->postJson($this->url, [])->assertUnprocessable();
        $this->postJson($this->url, ['channel_id' => 99999])->assertUnprocessable()->assertJsonStructure(['errors' => ['channel_id']]);
        $this->postJson($this->url, ['customer_group_id' => 'abc'])->assertUnprocessable();
        $this->postJson($this->url, ['company_id' => 0])->assertUnprocessable();
        $this->postJson($this->url, ['company_id' => 1, 'priority' => 100000])->assertUnprocessable();
    });

    it('manages assignments only with the price list permission of the user', function () {
        Sanctum::actingAs($this->userWithPermissions(['pricing.prices.view', 'pricing.prices.update']), ALL_PRICING_ABILITIES);

        $this->postJson($this->url, ['company_id' => 3])->assertForbidden();
        $this->getJson($this->url)->assertForbidden();
    });
});

describe('price rules', function () {
    beforeEach(fn () => Sanctum::actingAs($this->superAdmin(), ALL_PRICING_ABILITIES));

    it('creates each kind of rule and normalises the stored action', function () {
        $list = F::list('retail-rub');

        $this->postJson('/api/v1/admin/price-rules', [
            'name' => 'Spring', 'price_list_id' => $list->public_id, 'priority' => 2, 'stop_processing' => true,
            'conditions' => ['customer_group_ids' => [2, 2, '3'], 'min_quantity' => '10', 'category_ids' => []],
            'action' => ['type' => 'percent_off', 'value' => '5.50', 'amounts' => ['RUB' => '1']],
        ])->assertCreated()
            ->assertJsonPath('data.price_list.code', 'retail-rub')
            ->assertJsonPath('data.conditions.customer_group_ids', [2, 3])
            ->assertJsonPath('data.conditions.min_quantity', '10.0000')
            ->assertJsonPath('data.action.value', '5.5')
            ->assertJsonMissingPath('data.action.amounts');

        $this->postJson('/api/v1/admin/price-rules', ['name' => 'Fixed', 'action' => ['type' => 'fixed_off', 'amounts' => ['EUR' => '100']]])
            ->assertCreated()->assertJsonPath('data.action.amounts.EUR', '100')->assertJsonPath('data.price_list', null);

        $this->postJson('/api/v1/admin/price-rules', ['name' => 'Tiers', 'action' => ['type' => 'tier_table', 'tiers' => [['min_qty' => '50', 'percent' => '10'], ['min_qty' => '10', 'percent' => '5']]]])
            ->assertCreated()->assertJsonPath('data.action.tiers.0.min_qty', '10')->assertJsonPath('data.action.tiers.1.percent', '10');

        expect(PriceRule::query()->count())->toBe(3);
    });

    it('validates actions, tiers and conditions', function () {
        $post = fn (array $body) => $this->postJson('/api/v1/admin/price-rules', ['name' => 'r', ...$body]);

        $post(['action' => ['type' => 'percent_off']])->assertUnprocessable()->assertJsonStructure(['errors' => ['action.value']]);
        $post(['action' => ['type' => 'percent_off', 'value' => '101']])->assertUnprocessable();
        $post(['action' => ['type' => 'fixed_price']])->assertUnprocessable();
        $post(['action' => ['type' => 'fixed_price', 'amounts' => ['EUR' => '-5']]])->assertUnprocessable();
        $post(['action' => ['type' => 'fixed_price', 'amounts' => ['eur' => '5']]])->assertUnprocessable()->assertJsonPath('code', 'price-rule-amounts');
        $post(['action' => ['type' => 'tier_table']])->assertUnprocessable();
        $post(['action' => ['type' => 'tier_table', 'tiers' => [['min_qty' => '5', 'percent' => '1'], ['min_qty' => '5.0', 'percent' => '2']]]])->assertUnprocessable()->assertJsonPath('code', 'price-rule-tiers');
        $post(['action' => ['type' => 'nope']])->assertUnprocessable();
        $post(['action' => 'x'])->assertUnprocessable();
        $post(['action' => ['type' => 'percent_off', 'value' => '5'], 'conditions' => ['bogus' => [1]]])->assertUnprocessable();
        $post(['action' => ['type' => 'percent_off', 'value' => '5'], 'conditions' => ['category_ids' => ['a']]])->assertUnprocessable();
        $post(['action' => ['type' => 'percent_off', 'value' => '5'], 'conditions' => ['category_ids' => range(1, 101)]])->assertUnprocessable();
        $post(['action' => ['type' => 'percent_off', 'value' => '5'], 'price_list_id' => 'missing'])->assertUnprocessable();
        $post(['action' => ['type' => 'percent_off', 'value' => '5'], 'valid_from' => '2030-01-02', 'valid_to' => '2030-01-01'])->assertUnprocessable();
    });

    it('lists, filters, updates and deletes rules', function () {
        $list = F::list('retail-rub');
        $mine = PriceRule::factory()->create(['name' => 'Mine', 'price_list_id' => $list->id, 'priority' => 2]);
        PriceRule::factory()->create(['name' => 'Global', 'priority' => 1]);

        $this->getJson('/api/v1/admin/price-rules')->assertOk()->assertJsonPath('data.0.name', 'Global');
        $this->getJson("/api/v1/admin/price-rules?filter[price_list]={$list->public_id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Mine');
        $this->patchJson("/api/v1/admin/price-rules/{$mine->public_id}", ['is_active' => false, 'action' => ['type' => 'fixed_off', 'amounts' => ['RUB' => '700']]])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.action.amounts.RUB', '700');
        $this->deleteJson("/api/v1/admin/price-rules/{$mine->public_id}")->assertNoContent();
        expect(PriceRule::query()->count())->toBe(1);
    });
});

describe('price resolution endpoint', function () {
    beforeEach(function () {
        Sanctum::actingAs($this->superAdmin(), ALL_PRICING_ABILITIES);
        $this->retail = F::list('retail-rub');
        F::price($this->retail, $this->variant, 100000, compareAt: 150000);
        F::price($this->retail, $this->variant, 80000, '10');
        $this->body = fn (array $extra = []) => ['variant_id' => $this->variant->public_id, 'context' => ['currency' => 'RUB'], ...$extra];
    });

    it('returns the price with applied rules and the stage trace', function () {
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'])->create(['name' => 'Ten off']);

        $this->postJson('/api/v1/admin/pricing/resolve', ($this->body)(['quantity' => '10']))
            ->assertOk()
            ->assertJsonPath('data.unit_price.amount', '72000')
            ->assertJsonPath('data.original_unit_price.amount', '80000')
            ->assertJsonPath('data.compare_at_price', null)
            ->assertJsonPath('data.applied_rules.0.name', 'Ten off')
            ->assertJsonPath('data.price_list_id', $this->retail->public_id)
            ->assertJsonPath('data.converted', false)
            ->assertJsonPath('data.trace.0.stage', 'base');

        $this->postJson('/api/v1/admin/pricing/resolve', ($this->body)())->assertOk()->assertJsonPath('data.compare_at_price.amount', '150000');
    });

    it('applies option modifiers and conversion', function () {
        $this->postJson('/api/v1/admin/pricing/resolve', ($this->body)([
            'context' => ['currency' => 'EUR'],
            'modifiers' => [['type' => 'percent', 'percent' => '10'], ['type' => 'fixed', 'amount' => 500]],
        ]))->assertOk()->assertJsonPath('data.unit_price.amount', '1534')->assertJsonPath('data.converted', true)->assertJsonPath('data.rate.rate', '0.0094');
    });

    it('validates input and reports missing prices', function () {
        $post = fn (array $body) => $this->postJson('/api/v1/admin/pricing/resolve', $body);

        $post(['context' => ['currency' => 'RUB']])->assertUnprocessable();
        $post(($this->body)(['context' => ['currency' => 'ZZZ']]))->assertUnprocessable();
        $post(($this->body)(['quantity' => '-1']))->assertUnprocessable();
        $post(($this->body)(['modifiers' => [['type' => 'fixed']]]))->assertUnprocessable();
        $post(($this->body)(['modifiers' => 'x']))->assertUnprocessable();
        $post(($this->body)(['context' => ['currency' => 'RUB', 'company_id' => 'abc']]))->assertUnprocessable();
        $post(['variant_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'context' => ['currency' => 'RUB']])->assertUnprocessable()->assertJsonPath('code', 'price-variant-missing');
        $post(['variant_id' => F::variant('NOPRICE')->public_id, 'context' => ['currency' => 'RUB']])->assertUnprocessable()->assertJsonPath('code', 'price-not-found');
    });

    it('needs the price list permission to probe customer scoped contexts', function () {
        Sanctum::actingAs($this->userWithPermissions(['pricing.prices.view']), ALL_PRICING_ABILITIES);

        $this->postJson('/api/v1/admin/pricing/resolve', ($this->body)())->assertOk();
        $this->postJson('/api/v1/admin/pricing/resolve', ($this->body)(['context' => ['currency' => 'RUB', 'customer_group_id' => 7]]))->assertForbidden();
    });
});
