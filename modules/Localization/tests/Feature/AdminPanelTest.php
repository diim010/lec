<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Localization\Domain\Models\Channel;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Filament\Resources\Channels\Pages\CreateChannel;
use Modules\Localization\Filament\Resources\Channels\Pages\EditChannel;
use Modules\Localization\Filament\Resources\Channels\Pages\ListChannels;
use Modules\Localization\Filament\Resources\Countries\Pages\EditCountry;
use Modules\Localization\Filament\Resources\Countries\Pages\ListCountries;
use Modules\Localization\Filament\Resources\Currencies\Pages\ManageCurrencies;
use Modules\Localization\Filament\Resources\ExchangeRates\Pages\ManageExchangeRates;
use Modules\Localization\Filament\Resources\Locales\Pages\ManageLocales;
use Modules\Localization\Filament\Resources\Units\Pages\ManageUnits;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('renders all localization screens', function () {
    foreach ([ManageLocales::class, ManageCurrencies::class, ManageExchangeRates::class, ListCountries::class, ManageUnits::class, ListChannels::class, CreateChannel::class] as $page) {
        Livewire::test($page)->assertOk();
    }

    Livewire::test(EditCountry::class, ['record' => Country::query()->where('code', 'RU')->value('public_id')])->assertOk();
    Livewire::test(EditChannel::class, ['record' => Channel::query()->where('code', 'ru-store')->value('public_id')])->assertOk();
});

it('the settings cluster becomes reachable once localization screens exist', function () {
    $this->get('/admin/settings')->assertRedirect();
});

it('creates a channel with translations and validates defaults against selections', function () {
    Livewire::test(CreateChannel::class)
        ->fillForm([
            'code' => 'kz-store', 'name' => ['ru' => 'Казахстан', 'en' => 'Kazakhstan'], 'type' => 'storefront',
            'locales' => ['ru'], 'default_locale' => 'en', 'currencies' => ['KZT'], 'default_currency' => 'KZT',
            'tax_mode' => 'inclusive', 'tax_address_basis' => 'shipping',
        ])
        ->call('create')
        ->assertHasFormErrors(['default_locale']);

    Livewire::test(CreateChannel::class)
        ->fillForm([
            'code' => 'kz-store', 'name' => ['ru' => 'Казахстан', 'en' => 'Kazakhstan'], 'type' => 'storefront',
            'locales' => ['ru'], 'default_locale' => 'ru', 'currencies' => ['KZT'], 'default_currency' => 'KZT',
            'tax_mode' => 'inclusive', 'tax_address_basis' => 'shipping', 'country_codes' => ['KZ'], 'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $channel = Channel::query()->where('code', 'kz-store')->sole();
    expect($channel->getTranslation('name', 'en'))->toBe('Kazakhstan')->and($channel->country_codes)->toBe(['KZ']);
});

it('records a manual exchange rate from the panel', function () {
    Livewire::test(ManageExchangeRates::class)
        ->callAction('create', ['base_currency' => 'USD', 'quote_currency' => 'KZT', 'rate' => '505.25', 'valid_from' => now()->toDateTimeString()])
        ->assertHasNoActionErrors();

    $this->assertDatabaseHas('loc_exchange_rates', ['base_currency' => 'USD', 'quote_currency' => 'KZT', 'source' => 'manual']);
});
