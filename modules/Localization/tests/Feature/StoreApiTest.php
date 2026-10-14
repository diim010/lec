<?php

use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(fn () => $this->seed(LocalizationSeeder::class));

it('resolves the default channel, locale and currency', function () {
    $this->getJson('/api/v1/store/context', ['Accept-Language' => 'fr-FR,fr;q=0.9'])
        ->assertOk()
        ->assertHeader('X-Channel', 'ru-store')
        ->assertHeader('Content-Language', 'ru')
        ->assertJsonPath('data.channel.code', 'ru-store')
        ->assertJsonPath('data.currency', 'RUB')
        ->assertJsonPath('data.prices_include_tax', true);
});

it('honours X-Channel, Accept-Language and X-Currency within the channel', function () {
    $this->getJson('/api/v1/store/context', ['X-Channel' => 'eu-b2b', 'Accept-Language' => 'ru-RU,ru;q=0.9', 'X-Currency' => 'USD'])
        ->assertOk()
        ->assertJsonPath('data.channel.code', 'eu-b2b')
        ->assertJsonPath('data.locale', 'ru')
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.prices_include_tax', false);
});

it('rejects currencies the channel does not sell in and unknown channels', function () {
    $this->getJson('/api/v1/store/context', ['X-Currency' => 'CNY'])->assertStatus(422)->assertJsonPath('status', 422);
    $this->getJson('/api/v1/store/context', ['X-Channel' => 'nope'])->assertNotFound();
});

it('lists channel countries with regions and localized names', function () {
    $this->getJson('/api/v1/store/countries?include=regions', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.3.code', 'RU')
        ->assertJsonPath('data.3.name', 'Russia')
        ->assertJsonFragment(['code' => 'MOW', 'name' => 'Moscow']);
});
