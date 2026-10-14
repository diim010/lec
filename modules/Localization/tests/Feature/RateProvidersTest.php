<?php

use Illuminate\Support\Facades\Http;
use Modules\Localization\Application\Actions\FetchExchangeRates;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Localization\Domain\Models\Currency;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Localization\Infrastructure\Rates\CbrRateProvider;
use Modules\Localization\Infrastructure\Rates\EcbRateProvider;

beforeEach(fn () => $this->seed(LocalizationSeeder::class));

it('parses the Bank of Russia feed (windows-1251, nominal) and stores rates for active currencies only', function () {
    $xml = mb_convert_encoding(<<<'XML'
        <?xml version="1.0" encoding="windows-1251"?>
        <ValCurs Date="07.10.2026" name="Foreign Currency Market">
            <Valute ID="R01235"><NumCode>840</NumCode><CharCode>USD</CharCode><Nominal>1</Nominal><Name>Доллар США</Name><Value>98,0000</Value></Valute>
            <Valute ID="R01335"><NumCode>398</NumCode><CharCode>KZT</CharCode><Nominal>100</Nominal><Name>Тенге</Name><Value>19,2300</Value></Valute>
            <Valute ID="R01820"><NumCode>392</NumCode><CharCode>JPY</CharCode><Nominal>100</Nominal><Name>Иен</Name><Value>65,0000</Value></Valute>
        </ValCurs>
        XML, 'Windows-1251', 'UTF-8');
    Http::fake([CbrRateProvider::URL.'*' => Http::response($xml)]);

    $count = FetchExchangeRates::make()->handle(new CbrRateProvider, new DateTimeImmutable('2026-10-07'));

    expect($count)->toBe(2); // JPY is not an active currency
    $usd = ExchangeRate::query()->where('source', 'cbr')->where('quote_currency', 'USD')->sole();
    expect(round((float) $usd->rate, 8))->toBe(round(1 / 98, 8));
    $kzt = ExchangeRate::query()->where('source', 'cbr')->where('quote_currency', 'KZT')->sole();
    expect(round((float) $kzt->rate, 6))->toBe(round(100 / 19.23, 6));

    // idempotent per day
    FetchExchangeRates::make()->handle(new CbrRateProvider, new DateTimeImmutable('2026-10-07'));
    expect(ExchangeRate::query()->where('source', 'cbr')->count())->toBe(2);
});

it('skips a feed whose base currency is not active', function () {
    Http::fake([EcbRateProvider::URL => Http::response('<x/>')]);
    Currency::query()->where('code', 'EUR')->update(['is_active' => false]);

    expect(FetchExchangeRates::make()->handle(new EcbRateProvider))->toBe(0);
    Http::assertNothingSent();
});
