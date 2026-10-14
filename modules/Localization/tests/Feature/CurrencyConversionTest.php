<?php

use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Contracts\LocaleProvider;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Contracts\ExchangeRateRepository;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Domain\Models\Locale;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    ExchangeRate::query()->delete();
    $this->rate = fn (string $b, string $q, string $r, string $at = '2026-01-01', string $source = 'manual') => ExchangeRate::create(['base_currency' => $b, 'quote_currency' => $q, 'rate' => $r, 'source' => $source, 'valid_from' => $at]);
});

it('converts with a direct rate and returns the snapshot', function () {
    ($this->rate)('USD', 'RUB', '95.5');

    $result = app(CurrencyConverter::class)->convert(Money::of('10.00', 'USD'), 'RUB');

    expect($result->money->decimal())->toBe('955.00')
        ->and($result->rate->rate)->toBe('95.5')
        ->and($result->rate->source)->toBe('manual');
});

it('uses the inverse of a stored rate', function () {
    ($this->rate)('EUR', 'USD', '1.25');

    expect(app(CurrencyConverter::class)->convert(Money::of('100', 'USD'), 'EUR')->money->decimal())->toBe('80.00');
});

it('crosses through the base currency when no direct pair exists', function () {
    ($this->rate)('RUB', 'USD', '0.01');
    ($this->rate)('RUB', 'CNY', '0.08');

    $result = app(CurrencyConverter::class)->convert(Money::of('100', 'USD'), 'CNY');

    expect($result->money->decimal())->toBe('800.00')
        ->and($result->rate->source)->toStartWith('cross:');
});

it('picks the rate valid at the requested moment and prefers manual over feeds', function () {
    ($this->rate)('USD', 'RUB', '90', '2026-01-01');
    ($this->rate)('USD', 'RUB', '100', '2026-06-01');
    ($this->rate)('USD', 'RUB', '101', '2026-06-01', 'cbr');

    $repo = app(ExchangeRateRepository::class);

    expect($repo->rateAt('USD', 'RUB', new DateTimeImmutable('2026-03-01'))->rate)->toBe('90')
        ->and($repo->rateAt('USD', 'RUB', new DateTimeImmutable('2026-07-01'))->rate)->toBe('100');
});

it('reproduces document amounts from a stored snapshot after rates change', function () {
    ($this->rate)('USD', 'RUB', '90');
    $converter = app(CurrencyConverter::class);
    $snapshot = $converter->convert(Money::of('10', 'USD'), 'RUB')->rate;

    ($this->rate)('USD', 'RUB', '120', now()->toDateTimeString());

    expect($converter->convertWith(Money::of('10', 'USD'), $snapshot)->decimal())->toBe('900.00');
});

it('throws a domain error when no rate can be found', function () {
    app(ExchangeRateRepository::class)->rateAt('USD', 'KZT');
})->throws(ExchangeRateNotFound::class);

it('applies cash rounding steps', function () {
    Currency::query()->where('code', 'CHF')->update(['is_active' => true]);

    expect(app(CurrencyConverter::class)->round(Money::of('10.03', 'CHF'), cash: true)->decimal())->toBe('10.05')
        ->and(app(CurrencyConverter::class)->round(Money::of('10.02', 'CHF'), cash: true)->decimal())->toBe('10.00')
        ->and(app(CurrencyConverter::class)->round(Money::of('10.03', 'CHF'))->decimal())->toBe('10.03');
});

it('rebinds Core providers to the database and refreshes caches on change', function () {
    expect(app(CurrencyProvider::class)->base())->toBe('RUB')
        ->and(app(CurrencyProvider::class)->activeOptions())->toHaveKey('EUR')
        ->and(app(LocaleProvider::class)->active())->toBe(['ru', 'en']);

    Currency::query()->where('code', 'JPY')->doesntExist() && Currency::create(['code' => 'JPY', 'name' => ['en' => 'Yen'], 'symbol' => '¥', 'decimals' => 0]);
    app()->forgetInstance(CurrencyProvider::class);

    expect(app(CurrencyProvider::class)->decimals('JPY'))->toBe(0);
});

it('keeps a single default locale and a single base currency', function () {
    Locale::query()->where('code', 'en')->first()->update(['is_default' => true]);
    Currency::query()->where('code', 'EUR')->first()->update(['is_base' => true]);

    expect(Locale::query()->where('is_default', true)->pluck('code')->all())->toBe(['en'])
        ->and(Currency::query()->where('is_base', true)->pluck('code')->all())->toBe(['EUR']);
});
