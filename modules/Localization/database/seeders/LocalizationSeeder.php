<?php

declare(strict_types=1);

namespace Modules\Localization\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Localization\Domain\Models\Channel;
use Modules\Localization\Domain\Models\Country;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Domain\Models\Locale;
use Modules\Localization\Domain\Models\Region;
use Modules\Localization\Domain\Models\UnitOfMeasure;

/**
 * Reference data. Idempotent (updateOrCreate by natural keys); safe to run on every deploy.
 */
final class LocalizationSeeder extends Seeder
{
    public function run(): void
    {
        $base = strtoupper((string) config('app.base_currency', 'RUB'));

        foreach ([
            ['code' => 'ru', 'name' => 'Russian', 'native_name' => 'Русский', 'is_default' => config('app.locale') === 'ru', 'sort' => 1],
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'is_default' => config('app.locale') !== 'ru', 'sort' => 2],
            ['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'is_active' => false, 'fallback_code' => 'en', 'sort' => 3],
        ] as $locale) {
            Locale::query()->updateOrCreate(['code' => $locale['code']], $locale);
        }

        foreach ([
            ['RUB', '643', 'Российский рубль', 'Russian ruble', '₽', 2, null],
            ['USD', '840', 'Доллар США', 'US dollar', '$', 2, null],
            ['EUR', '978', 'Евро', 'Euro', '€', 2, null],
            ['CNY', '156', 'Китайский юань', 'Chinese yuan', '¥', 2, null],
            ['KZT', '398', 'Казахстанский тенге', 'Kazakhstani tenge', '₸', 2, null],
            ['BYN', '933', 'Белорусский рубль', 'Belarusian ruble', 'Br', 2, null],
            ['GBP', '826', 'Фунт стерлингов', 'Pound sterling', '£', 2, null],
            ['CHF', '756', 'Швейцарский франк', 'Swiss franc', 'Fr', 2, 5],
            ['AED', '784', 'Дирхам ОАЭ', 'UAE dirham', 'د.إ', 2, null],
        ] as $i => [$code, $numeric, $ru, $en, $symbol, $decimals, $cashStep]) {
            Currency::query()->updateOrCreate(['code' => $code], [
                'numeric_code' => $numeric, 'name' => ['ru' => $ru, 'en' => $en], 'symbol' => $symbol,
                'decimals' => $decimals, 'cash_rounding_step' => $cashStep,
                'is_active' => in_array($code, [$base, 'RUB', 'USD', 'EUR', 'CNY', 'KZT'], true),
                'is_base' => $code === $base, 'sort' => $i,
            ]);
        }

        $postcode6 = ['fields' => ['line1', 'line2', 'city', 'region', 'postcode'], 'required' => ['line1', 'city', 'postcode'], 'postcode_regex' => '^\d{6}$'];
        $postcode5 = ['fields' => ['line1', 'line2', 'postcode', 'city'], 'required' => ['line1', 'city', 'postcode'], 'postcode_regex' => '^\d{5}$'];

        foreach ([
            ['RU', 'RUS', '643', 'Россия', 'Russia', '+7', 'RUB', false, $postcode6],
            ['BY', 'BLR', '112', 'Беларусь', 'Belarus', '+375', 'BYN', false, $postcode6],
            ['KZ', 'KAZ', '398', 'Казахстан', 'Kazakhstan', '+7', 'KZT', false, $postcode6],
            ['AM', 'ARM', '051', 'Армения', 'Armenia', '+374', null, false, null],
            ['UZ', 'UZB', '860', 'Узбекистан', 'Uzbekistan', '+998', null, false, $postcode6],
            ['CN', 'CHN', '156', 'Китай', 'China', '+86', 'CNY', false, $postcode6],
            ['AE', 'ARE', '784', 'ОАЭ', 'United Arab Emirates', '+971', 'AED', false, null],
            ['TR', 'TUR', '792', 'Турция', 'Turkey', '+90', null, false, $postcode5],
            ['US', 'USA', '840', 'США', 'United States', '+1', 'USD', false, ['fields' => ['line1', 'line2', 'city', 'region', 'postcode'], 'required' => ['line1', 'city', 'region', 'postcode'], 'postcode_regex' => '^\d{5}(-\d{4})?$']],
            ['GB', 'GBR', '826', 'Великобритания', 'United Kingdom', '+44', 'GBP', false, ['fields' => ['line1', 'line2', 'city', 'postcode'], 'required' => ['line1', 'city', 'postcode']]],
            ['CH', 'CHE', '756', 'Швейцария', 'Switzerland', '+41', 'CHF', false, ['fields' => ['line1', 'postcode', 'city'], 'required' => ['line1', 'city', 'postcode'], 'postcode_regex' => '^\d{4}$']],
            ['DE', 'DEU', '276', 'Германия', 'Germany', '+49', 'EUR', true, $postcode5],
            ['FR', 'FRA', '250', 'Франция', 'France', '+33', 'EUR', true, $postcode5],
            ['IT', 'ITA', '380', 'Италия', 'Italy', '+39', 'EUR', true, $postcode5],
            ['ES', 'ESP', '724', 'Испания', 'Spain', '+34', 'EUR', true, $postcode5],
            ['NL', 'NLD', '528', 'Нидерланды', 'Netherlands', '+31', 'EUR', true, ['fields' => ['line1', 'postcode', 'city'], 'required' => ['line1', 'city', 'postcode'], 'postcode_regex' => '^\d{4}\s?[A-Z]{2}$']],
            ['PL', 'POL', '616', 'Польша', 'Poland', '+48', null, true, ['fields' => ['line1', 'postcode', 'city'], 'required' => ['line1', 'city', 'postcode'], 'postcode_regex' => '^\d{2}-\d{3}$']],
            ['AT', 'AUT', '040', 'Австрия', 'Austria', '+43', 'EUR', true, ['fields' => ['line1', 'postcode', 'city'], 'required' => ['line1', 'city', 'postcode'], 'postcode_regex' => '^\d{4}$']],
        ] as [$code, $iso3, $numeric, $ru, $en, $phone, $currency, $eu, $format]) {
            Country::query()->updateOrCreate(['code' => $code], [
                'iso3' => $iso3, 'numeric_code' => $numeric, 'name' => ['ru' => $ru, 'en' => $en],
                'phone_code' => $phone, 'currency_code' => $currency, 'is_eu' => $eu, 'address_format' => $format,
            ]);
        }

        foreach ([
            ['MOW', 'Москва', 'Moscow'], ['SPE', 'Санкт-Петербург', 'Saint Petersburg'], ['MOS', 'Московская область', 'Moscow Oblast'],
            ['LEN', 'Ленинградская область', 'Leningrad Oblast'], ['KDA', 'Краснодарский край', 'Krasnodar Krai'],
            ['SVE', 'Свердловская область', 'Sverdlovsk Oblast'], ['NVS', 'Новосибирская область', 'Novosibirsk Oblast'],
            ['TA', 'Республика Татарстан', 'Republic of Tatarstan'],
        ] as [$code, $ru, $en]) {
            Region::query()->updateOrCreate(['country_code' => 'RU', 'code' => $code], ['name' => ['ru' => $ru, 'en' => $en]]);
        }

        $pcs = UnitOfMeasure::query()->updateOrCreate(['code' => 'pcs'], ['name' => ['ru' => 'Штука', 'en' => 'Piece'], 'symbol' => ['ru' => 'шт', 'en' => 'pcs'], 'dimension' => 'count', 'factor' => '1', 'precision' => 0]);
        $kg = UnitOfMeasure::query()->updateOrCreate(['code' => 'kg'], ['name' => ['ru' => 'Килограмм', 'en' => 'Kilogram'], 'symbol' => ['ru' => 'кг', 'en' => 'kg'], 'dimension' => 'mass', 'factor' => '1', 'precision' => 3]);
        $m = UnitOfMeasure::query()->updateOrCreate(['code' => 'm'], ['name' => ['ru' => 'Метр', 'en' => 'Metre'], 'symbol' => ['ru' => 'м', 'en' => 'm'], 'dimension' => 'length', 'factor' => '1', 'precision' => 2]);
        $l = UnitOfMeasure::query()->updateOrCreate(['code' => 'l'], ['name' => ['ru' => 'Литр', 'en' => 'Litre'], 'symbol' => ['ru' => 'л', 'en' => 'l'], 'dimension' => 'volume', 'factor' => '1', 'precision' => 3]);
        UnitOfMeasure::query()->updateOrCreate(['code' => 'g'], ['name' => ['ru' => 'Грамм', 'en' => 'Gram'], 'symbol' => ['ru' => 'г', 'en' => 'g'], 'dimension' => 'mass', 'base_unit_id' => $kg->id, 'factor' => '0.001', 'precision' => 0]);
        UnitOfMeasure::query()->updateOrCreate(['code' => 'cm'], ['name' => ['ru' => 'Сантиметр', 'en' => 'Centimetre'], 'symbol' => ['ru' => 'см', 'en' => 'cm'], 'dimension' => 'length', 'base_unit_id' => $m->id, 'factor' => '0.01', 'precision' => 1]);
        UnitOfMeasure::query()->updateOrCreate(['code' => 'ml'], ['name' => ['ru' => 'Миллилитр', 'en' => 'Millilitre'], 'symbol' => ['ru' => 'мл', 'en' => 'ml'], 'dimension' => 'volume', 'base_unit_id' => $l->id, 'factor' => '0.001', 'precision' => 0]);
        UnitOfMeasure::query()->updateOrCreate(['code' => 'pack'], ['name' => ['ru' => 'Упаковка', 'en' => 'Pack'], 'symbol' => ['ru' => 'уп', 'en' => 'pk'], 'dimension' => 'count', 'base_unit_id' => $pcs->id, 'factor' => '1', 'precision' => 0]);
        UnitOfMeasure::query()->updateOrCreate(['code' => 'pallet'], ['name' => ['ru' => 'Паллета', 'en' => 'Pallet'], 'symbol' => ['ru' => 'пал', 'en' => 'plt'], 'dimension' => 'count', 'base_unit_id' => $pcs->id, 'factor' => '1', 'precision' => 0]);

        Channel::query()->updateOrCreate(['code' => 'ru-store'], [
            'name' => ['ru' => 'Интернет-магазин (RU)', 'en' => 'Online store (RU)'], 'type' => 'storefront',
            'default_locale' => 'ru', 'locales' => ['ru', 'en'], 'default_currency' => 'RUB', 'currencies' => ['RUB', 'USD', 'EUR'],
            'tax_mode' => 'inclusive', 'tax_address_basis' => 'shipping', 'country_codes' => ['RU', 'BY', 'KZ', 'AM'], 'is_default' => true,
        ]);
        Channel::query()->updateOrCreate(['code' => 'eu-b2b'], [
            'name' => ['ru' => 'B2B-портал (ЕС)', 'en' => 'B2B portal (EU)'], 'type' => 'b2b_portal',
            'default_locale' => 'en', 'locales' => ['en', 'ru'], 'default_currency' => 'EUR', 'currencies' => ['EUR', 'USD'],
            'tax_mode' => 'exclusive', 'tax_address_basis' => 'shipping', 'country_codes' => ['DE', 'FR', 'IT', 'ES', 'NL', 'PL', 'AT'],
            'origin_address' => ['country_code' => 'DE', 'city' => 'Berlin', 'postcode' => '10115', 'line1' => 'Warehouse 1'],
        ]);

        // Demo rates so conversions work out of the box (replaced by the daily feed).
        foreach ([['RUB', 'USD', '0.01020000'], ['RUB', 'EUR', '0.00940000'], ['RUB', 'CNY', '0.07350000'], ['RUB', 'KZT', '5.20000000'], ['EUR', 'USD', '1.08500000']] as [$b, $q, $rate]) {
            ExchangeRate::query()->updateOrCreate(
                ['base_currency' => $b, 'quote_currency' => $q, 'source' => 'manual', 'valid_from' => now()->startOfDay()],
                ['rate' => $rate],
            );
        }
    }
}
