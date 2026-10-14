<?php

/**
 * Regression tests for gate finding F6 (docs/qa/phase-3-gate.md).
 */

use Laravel\Sanctum\Sanctum;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Localization\Domain\Models\Channel;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Domain\Models\Locale;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    Sanctum::actingAs($this->superAdmin(), ['*']);
});

it('refuses to delete referenced currencies, locales and the default channel', function () {
    $this->deleteJson('/api/v1/admin/currencies/'.Currency::query()->where('code', 'EUR')->value('public_id'))->assertStatus(409)->assertJsonPath('code', 'currency_in_use');
    $this->deleteJson('/api/v1/admin/locales/'.Locale::query()->where('code', 'ru')->value('public_id'))->assertStatus(409)->assertJsonPath('code', 'locale_in_use');
    $this->deleteJson('/api/v1/admin/channels/'.Channel::query()->where('is_default', true)->value('public_id'))->assertStatus(409)->assertJsonPath('code', 'channel_undeletable');

});

it('keeps at least one active channel', function () {
    $other = Channel::query()->where('is_default', false)->firstOrFail();
    $other->update(['is_active' => false]); // allowed: the default stays active

    expect(fn () => Channel::query()->where('is_default', true)->firstOrFail()->update(['is_active' => false]))->toThrow(DomainRuleViolation::class);
    expect(fn () => Channel::query()->where('is_default', true)->firstOrFail()->delete())->toThrow(DomainRuleViolation::class);
});

it('locks currency precision once the currency is used', function () {
    $usd = Currency::query()->where('code', 'USD')->firstOrFail();

    expect(fn () => $usd->update(['decimals' => 0]))->toThrow(DomainRuleViolation::class);

    $unused = Currency::create(['code' => 'JPY', 'name' => ['en' => 'Yen'], 'symbol' => '¥', 'decimals' => 2]);
    $unused->update(['decimals' => 0]);
    expect($unused->fresh()->decimals)->toBe(0);
});

it('bounds manual rates, guards big deviations and keeps provenance on update', function () {
    $this->postJson('/api/v1/admin/exchange-rates', ['base' => 'USD', 'quote' => 'KZT', 'rate' => '0.00000001'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/exchange-rates', ['base' => 'USD', 'quote' => 'KZT', 'rate' => '99999999999'])->assertUnprocessable();

    $this->postJson('/api/v1/admin/exchange-rates', ['base' => 'USD', 'quote' => 'KZT', 'rate' => '500', 'valid_from' => now()->subDay()->toDateTimeString()])->assertCreated();
    $this->postJson('/api/v1/admin/exchange-rates', ['base' => 'USD', 'quote' => 'KZT', 'rate' => '50'])->assertUnprocessable()->assertJsonPath('code', 'rate_deviation');
    $id = $this->postJson('/api/v1/admin/exchange-rates', ['base' => 'USD', 'quote' => 'KZT', 'rate' => '50', 'confirm_deviation' => true])->assertCreated()->json('data.id');

    $before = ExchangeRate::query()->where('public_id', $id)->firstOrFail();
    $this->patchJson("/api/v1/admin/exchange-rates/{$id}", ['base' => 'USD', 'quote' => 'KZT', 'rate' => '52'])->assertOk()->assertJsonPath('data.rate', '52');
    $after = $before->fresh();
    expect($after->valid_from->equalTo($before->valid_from))->toBeTrue()->and($after->source)->toBe('manual');
});

it('treats feed rates as immutable history', function () {
    $feed = ExchangeRate::create(['base_currency' => 'RUB', 'quote_currency' => 'KZT', 'rate' => '5.1', 'source' => 'cbr', 'valid_from' => now()->subDays(3)]);

    $this->patchJson("/api/v1/admin/exchange-rates/{$feed->public_id}", ['base' => 'RUB', 'quote' => 'KZT', 'rate' => '9'])->assertStatus(409)->assertJsonPath('code', 'rate_immutable');
});
