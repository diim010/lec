<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure\Rates;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Support\Facades\Http;
use Modules\Localization\Application\Data\FetchedRate;
use Modules\Localization\Domain\Contracts\ExchangeRateProvider;
use SimpleXMLElement;

/**
 * Bank of Russia daily rates (base RUB). Feed gives "RUB per N units of X";
 * stored as 1 RUB = (Nominal / Value) X.
 */
final class CbrRateProvider implements ExchangeRateProvider
{
    public const URL = 'https://www.cbr.ru/scripts/XML_daily.asp';

    public function source(): string
    {
        return 'cbr';
    }

    public function base(): string
    {
        return 'RUB';
    }

    public function fetch(DateTimeInterface $date): array
    {
        $xml = Http::timeout(15)->retry(2, 500)
            ->get(self::URL, ['date_req' => $date->format('d/m/Y')])
            ->throw()
            ->body();

        // The feed is windows-1251 encoded.
        $xml = (string) preg_replace('/encoding="windows-1251"/i', 'encoding="UTF-8"', mb_convert_encoding($xml, 'UTF-8', 'Windows-1251'));
        $doc = new SimpleXMLElement($xml);
        $rates = [];

        foreach ($doc->Valute as $valute) {
            $value = (float) str_replace(',', '.', (string) $valute->Value);
            $nominal = (int) $valute->Nominal;
            if ($value <= 0 || $nominal <= 0) {
                continue;
            }

            $rate = BigDecimal::of($nominal)->dividedBy(str_replace(',', '.', (string) $valute->Value), 8, RoundingMode::HalfUp);
            $rates[] = new FetchedRate('RUB', (string) $valute->CharCode, (string) $rate);
        }

        return $rates;
    }
}
