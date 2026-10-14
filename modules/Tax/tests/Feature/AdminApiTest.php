<?php

use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\Tax\Database\Seeders\TaxSeeder;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;

beforeEach(fn () => $this->seed(TaxSeeder::class));

it('requires authentication and the matching ability', function () {
    $this->getJson('/api/v1/admin/tax/zones')->assertUnauthorized();

    Sanctum::actingAs($this->superAdmin(), ['tax.classes.view']);
    $this->getJson('/api/v1/admin/tax/zones')->assertForbidden()->assertJsonPath('code', 'forbidden');
    $this->getJson('/api/v1/admin/tax/classes')->assertOk();
    $this->postJson('/api/v1/admin/tax/classes', [])->assertForbidden();
});

it('limits ordinary users to the permissions they hold', function () {
    Sanctum::actingAs($this->userWithPermissions(['tax.rates.view']), ['tax.rates.view', 'tax.rates.create']);

    $this->getJson('/api/v1/admin/tax/rates')->assertOk();
    $this->postJson('/api/v1/admin/tax/rates', ['zone_id' => 'x'])->assertForbidden();
    $this->getJson('/api/v1/admin/tax/zones')->assertForbidden();
});

it('lists zones with members and filters by code', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.zones.view']);

    $this->getJson('/api/v1/admin/tax/zones?include=members&filter[code]=DE')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.members.0.country_code', 'DE')
        ->assertJsonPath('data.0.name.ru', 'Германия');
});

it('creates, updates and deletes a zone with members', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.zones.view', 'tax.zones.create', 'tax.zones.update', 'tax.zones.delete']);

    $id = $this->postJson('/api/v1/admin/tax/zones', [
        'code' => 'US-CA', 'name' => ['en' => 'California'], 'priority' => 2,
        'members' => [['country_code' => 'US', 'region_code' => 'CA'], ['country_code' => 'US', 'postcode_pattern' => '90*']],
    ])->assertCreated()->assertJsonCount(2, 'data.members')->json('data.id');

    $this->postJson('/api/v1/admin/tax/zones', ['code' => 'US-CA', 'name' => ['en' => 'dup']])->assertUnprocessable()->assertJsonStructure(['errors' => ['code']]);
    $this->postJson('/api/v1/admin/tax/zones', ['code' => 'XX', 'name' => ['en' => 'x'], 'members' => [['country_code' => 'usa']]])->assertUnprocessable();

    $this->patchJson("/api/v1/admin/tax/zones/{$id}", ['members' => [['country_code' => 'US', 'region_code' => 'NV']]])
        ->assertOk()->assertJsonCount(1, 'data.members')->assertJsonPath('data.members.0.region_code', 'NV');

    $this->deleteJson("/api/v1/admin/tax/zones/{$id}")->assertNoContent();
    expect(TaxZone::where('code', 'US-CA')->exists())->toBeFalse();
});

it('refuses to delete a zone that has rates', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.zones.delete']);

    $this->deleteJson('/api/v1/admin/tax/zones/'.TaxZone::where('code', 'DE')->value('public_id'))
        ->assertStatus(409)->assertJsonPath('code', 'tax-zone-in-use');
});

it('manages classes and keeps a single default; classes in use cannot be deleted', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.classes.view', 'tax.classes.create', 'tax.classes.update', 'tax.classes.delete']);

    $id = $this->postJson('/api/v1/admin/tax/classes', ['code' => 'super_reduced', 'name' => ['en' => 'Super reduced'], 'kind' => 'reduced', 'is_default' => true])
        ->assertCreated()->assertJsonPath('data.kind', 'reduced')->assertJsonPath('data.is_default', true)->json('data.id');

    expect(TaxClass::where('is_default', true)->pluck('code')->all())->toBe(['super_reduced']);

    $this->postJson('/api/v1/admin/tax/classes', ['code' => 'bad', 'name' => ['en' => 'x'], 'kind' => 'nope'])->assertUnprocessable()->assertJsonStructure(['errors' => ['kind']]);

    $this->patchJson("/api/v1/admin/tax/classes/{$id}", ['is_default' => false])->assertOk();
    $this->deleteJson("/api/v1/admin/tax/classes/{$id}")->assertNoContent();

    $this->deleteJson('/api/v1/admin/tax/classes/'.TaxClass::where('code', 'standard')->value('public_id'))->assertStatus(409)->assertJsonPath('code', 'tax-class-in-use');
});

it('lists rates filtered by zone, class and date', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->getJson('/api/v1/admin/tax/rates?filter[zone]=DE&filter[class]=reduced&filter[active_at]=2026-10-07')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.rate', '7.0000')->assertJsonPath('data.0.zone.code', 'DE');

    $this->getJson('/api/v1/admin/tax/rates?filter[zone]=DE&filter[active_at]=2019-01-01')->assertOk()->assertJsonCount(0, 'data');
});

it('creates a rate, rejects overlapping periods with 409 and validates input', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view', 'tax.rates.create', 'tax.rates.update', 'tax.rates.delete']);

    $zone = TaxZone::where('code', 'DE')->value('public_id');
    $class = TaxClass::where('code', 'exempt')->value('public_id');

    $created = $this->postJson('/api/v1/admin/tax/rates', ['zone_id' => $zone, 'class_id' => $class, 'rate' => '12.5', 'valid_from' => '2026-01-01', 'valid_to' => '2027-01-01'])
        ->assertCreated()->assertJsonPath('data.rate', '12.5000')->assertJsonPath('data.code', 'DE_EXEMPT_12_5')->assertJsonPath('data.class.code', 'exempt');

    $this->postJson('/api/v1/admin/tax/rates', ['zone_id' => $zone, 'class_id' => $class, 'rate' => '13', 'valid_from' => '2026-06-01'])
        ->assertStatus(409)->assertJsonPath('code', 'tax-rate-overlap');

    $this->postJson('/api/v1/admin/tax/rates', ['zone_id' => $zone, 'class_id' => $class, 'rate' => '101', 'valid_from' => '2030-01-01'])->assertUnprocessable()->assertJsonStructure(['errors' => ['rate']]);
    $this->postJson('/api/v1/admin/tax/rates', ['zone_id' => 'nope', 'class_id' => $class, 'rate' => '5', 'valid_from' => '2030-01-01'])->assertUnprocessable()->assertJsonStructure(['errors' => ['zone_id']]);

    $id = $created->json('data.id');
    $this->patchJson("/api/v1/admin/tax/rates/{$id}", ['rate' => '12', 'valid_to' => '2026-12-01'])->assertOk()->assertJsonPath('data.rate', '12.0000');
    $this->patchJson("/api/v1/admin/tax/rates/{$id}", ['zone_id' => $zone])->assertUnprocessable();
    $this->deleteJson("/api/v1/admin/tax/rates/{$id}")->assertNoContent();
});

it('manages rules and validates conditions', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rules.view', 'tax.rules.create', 'tax.rules.update', 'tax.rules.delete']);

    $id = $this->postJson('/api/v1/admin/tax/rules', [
        'name' => 'Books', 'type' => 'rate_override', 'priority' => 3,
        'conditions' => ['class_codes' => ['reduced'], 'customer_type' => 'person'], 'action' => ['rate' => '5'],
        'legal_note' => ['en' => 'Reduced for books'],
    ])->assertCreated()->assertJsonPath('data.action.rate', '5')->assertJsonPath('data.legal_note.en', 'Reduced for books')->json('data.id');

    $this->postJson('/api/v1/admin/tax/rules', ['name' => 'x', 'type' => 'rate_override'])->assertUnprocessable()->assertJsonStructure(['errors' => ['action.rate']]);
    $this->postJson('/api/v1/admin/tax/rules', ['name' => 'x', 'type' => 'exemption', 'conditions' => ['unknown' => 1]])->assertUnprocessable();
    $this->postJson('/api/v1/admin/tax/rules', ['name' => 'x', 'type' => 'exemption', 'conditions' => ['customer_type' => 'alien']])->assertUnprocessable();

    $this->getJson('/api/v1/admin/tax/rules?filter[type]=reverse_charge')->assertOk()->assertJsonCount(1, 'data');
    $this->patchJson("/api/v1/admin/tax/rules/{$id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->deleteJson("/api/v1/admin/tax/rules/{$id}")->assertNoContent();
    expect(TaxRule::count())->toBe(1);
});

it('previews a calculation: EU B2B reverse charge', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->postJson('/api/v1/admin/tax/calculate', [
        'price_mode' => 'exclusive', 'currency' => 'EUR', 'date' => '2026-10-07',
        'lines' => [['key' => 'a', 'tax_class' => 'standard', 'amount' => 10000, 'quantity' => 2]],
        'shipping' => ['key' => 'ship', 'tax_class' => 'shipping', 'amount' => 500],
        'customer' => ['type' => 'business', 'tax_id' => 'FR12345678901', 'tax_id_status' => 'valid'],
        'destination' => ['country_code' => 'FR'], 'origin' => ['country_code' => 'DE'],
    ])
        ->assertOk()
        ->assertJsonPath('data.reverse_charge', true)
        ->assertJsonPath('data.tax_total.amount', '0')
        ->assertJsonPath('data.gross_total.amount', '10500')
        ->assertJsonPath('data.gross_total.currency', 'EUR')
        ->assertJsonPath('data.lines.a.taxes.0.reverse_charge', true)
        ->assertJsonPath('data.legal_notes.0.en', 'Reverse charge — Art. 196 Directive 2006/112/EC');
});

it('does not zero the tax for a valid status without a tax id', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->postJson('/api/v1/admin/tax/calculate', [
        'price_mode' => 'exclusive', 'currency' => 'EUR', 'date' => '2026-10-07',
        'lines' => [['key' => 'a', 'tax_class' => 'standard', 'amount' => 10000]],
        'customer' => ['type' => 'business', 'tax_id_status' => 'valid'],
        'destination' => ['country_code' => 'FR'], 'origin' => ['country_code' => 'DE'],
    ])->assertOk()->assertJsonPath('data.reverse_charge', false)->assertJsonPath('data.tax_total.amount', '2000');
});

it('gates customer_id of the calculation sandbox behind tax.rules.view', function () {
    $payload = [
        'price_mode' => 'exclusive', 'currency' => 'EUR', 'lines' => [['key' => 'a', 'tax_class' => 'standard', 'amount' => 10000]],
        'destination' => ['country_code' => 'DE'], 'customer' => ['type' => 'business', 'customer_id' => 77],
    ];

    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);
    $this->postJson('/api/v1/admin/tax/calculate', $payload)->assertForbidden();
    $this->postJson('/api/v1/admin/tax/calculate', [...$payload, 'customer' => ['type' => 'business', 'company_id' => 5]])->assertForbidden();
    $this->postJson('/api/v1/admin/tax/calculate', [...$payload, 'customer' => ['type' => 'business']])->assertOk();

    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view', 'tax.rules.view']);
    $this->postJson('/api/v1/admin/tax/calculate', $payload)->assertOk();
});

it('previews a calculation: RU inclusive B2C with a document discount', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->postJson('/api/v1/admin/tax/calculate', [
        'price_mode' => 'inclusive', 'currency' => 'RUB', 'document_discount' => 2000,
        'lines' => [['key' => 'a', 'tax_class' => 'standard', 'amount' => 12000]],
        'destination' => ['country_code' => 'RU', 'postcode' => '101000'],
    ])
        ->assertOk()
        ->assertJsonPath('data.net_total.amount', '8333')
        ->assertJsonPath('data.tax_total.amount', '1667')
        ->assertJsonPath('data.summary.0.rate', '20.0000');
});

it('validates calculation input and rejects unknown tax classes', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->postJson('/api/v1/admin/tax/calculate', ['price_mode' => 'weird'])->assertUnprocessable()->assertJsonStructure(['errors' => ['price_mode', 'lines', 'destination']]);

    $this->postJson('/api/v1/admin/tax/calculate', [
        'price_mode' => 'exclusive', 'currency' => 'EUR', 'lines' => [['key' => 'a', 'tax_class' => 'nope', 'amount' => 100]], 'destination' => ['country_code' => 'DE'],
    ])->assertUnprocessable()->assertJsonPath('code', 'unknown-tax-class');

    Sanctum::actingAs($this->superAdmin(), ['tax.zones.view']);
    $this->postJson('/api/v1/admin/tax/calculate', [])->assertForbidden();
});

it('exposes the rate matrix', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->getJson('/api/v1/admin/tax/matrix?at=2026-10-07')
        ->assertOk()
        ->assertJsonPath('data.as_of', '2026-10-07')
        ->assertJsonStructure(['data' => ['classes', 'zones' => [['code', 'cells']]]]);

    $this->getJson('/api/v1/admin/tax/matrix?at=bad')->assertUnprocessable();
});

it('validates tax ids through the configured validator', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->postJson('/api/v1/admin/tax/validate-tax-id', ['country' => 'DE', 'tax_id' => 'DE123456789'])
        ->assertOk()->assertJsonPath('data.status', 'unavailable');

    config(['tax.vies.enabled' => true]);
    Http::fake(['*/ms/DE/vat/123456789' => Http::response(['isValid' => true, 'userError' => 'VALID', 'name' => 'ACME GmbH', 'address' => 'Berlin'])]);

    $this->postJson('/api/v1/admin/tax/validate-tax-id', ['country' => 'DE', 'tax_id' => 'DE 123456789'])
        ->assertOk()->assertJsonPath('data.status', 'valid')->assertJsonPath('data.name', 'ACME GmbH');
});

it('counts all seeded rates in the list endpoint', function () {
    Sanctum::actingAs($this->superAdmin(), ['tax.rates.view']);

    $this->getJson('/api/v1/admin/tax/rates?per_page=100')->assertOk()->assertJsonPath('meta.total', TaxRate::count());
});
