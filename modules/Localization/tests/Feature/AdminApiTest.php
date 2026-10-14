<?php

use Laravel\Sanctum\Sanctum;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Localization\Domain\Models\Channel;

beforeEach(fn () => $this->seed(LocalizationSeeder::class));

it('requires authentication and the matching ability', function () {
    $this->getJson('/api/v1/admin/currencies')->assertUnauthorized();

    Sanctum::actingAs($this->superAdmin(), ['localization.rates.view']);
    $this->getJson('/api/v1/admin/currencies')->assertForbidden()->assertJsonPath('code', 'forbidden');
});

it('lists, filters and sorts currencies', function () {
    Sanctum::actingAs($this->superAdmin(), ['localization.currencies.view']);

    $this->getJson('/api/v1/admin/currencies?filter[is_active]=1&sort=code')
        ->assertOk()
        ->assertJsonPath('data.0.code', 'CNY')
        ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'total']]);
});

it('creates a manual exchange rate and converts with it', function () {
    Sanctum::actingAs($this->superAdmin(), ['localization.rates.create', 'localization.rates.view']);

    $this->postJson('/api/v1/admin/exchange-rates', ['base' => 'USD', 'quote' => 'KZT', 'rate' => '510.5'])
        ->assertCreated()->assertJsonPath('data.source', 'manual')->assertJsonPath('data.rate', '510.5');

    $this->getJson('/api/v1/admin/exchange-rates/convert?amount=2&from=USD&to=KZT')
        ->assertOk()
        ->assertJsonPath('data.amount.amount', '102100')
        ->assertJsonPath('data.amount.currency', 'KZT')
        ->assertJsonPath('data.rate.rate', '510.5');
});

it('validates channel consistency (default must be among enabled locales/currencies)', function () {
    Sanctum::actingAs($this->superAdmin(), ['localization.channels.create']);

    $this->postJson('/api/v1/admin/channels', [
        'code' => 'kz-store', 'name' => ['ru' => 'KZ'], 'type' => 'storefront',
        'locales' => ['ru'], 'default_locale' => 'en', 'currencies' => ['KZT'], 'default_currency' => 'USD',
    ])->assertUnprocessable()->assertJsonStructure(['errors' => ['default_locale', 'default_currency']]);

    $this->postJson('/api/v1/admin/channels', [
        'code' => 'kz-store', 'name' => ['ru' => 'KZ'], 'type' => 'storefront',
        'locales' => ['ru'], 'default_locale' => 'ru', 'currencies' => ['KZT'], 'default_currency' => 'KZT', 'country_codes' => ['KZ'],
    ])->assertCreated()->assertJsonPath('data.code', 'kz-store');

    expect(Channel::query()->where('code', 'kz-store')->exists())->toBeTrue();
});

it('addresses countries by ISO code and updates them', function () {
    Sanctum::actingAs($this->superAdmin(), ['localization.countries.view', 'localization.countries.update']);

    $this->getJson('/api/v1/admin/countries/RU?include=regions')->assertOk()->assertJsonCount(8, 'data.regions');
    $this->patchJson('/api/v1/admin/countries/RU', ['phone_code' => '+7', 'code' => 'XX'])->assertUnprocessable();
    $this->patchJson('/api/v1/admin/countries/RU', ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
});
