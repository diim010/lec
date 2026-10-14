<?php

declare(strict_types=1);

namespace Modules\Localization\Infrastructure\Rates;

use DateTimeInterface;
use Illuminate\Support\Facades\Http;
use Modules\Localization\Application\Data\FetchedRate;
use Modules\Localization\Domain\Contracts\ExchangeRateProvider;
use SimpleXMLElement;

/**
 * European Central Bank reference rates (base EUR, today's publication only).
 */
final class EcbRateProvider implements ExchangeRateProvider
{
    public const URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    public function source(): string
    {
        return 'ecb';
    }

    public function base(): string
    {
        return 'EUR';
    }

    public function fetch(DateTimeInterface $date): array
    {
        $doc = new SimpleXMLElement(Http::timeout(15)->retry(2, 500)->get(self::URL)->throw()->body());
        $doc->registerXPathNamespace('e', 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref');
        $rates = [];

        foreach ($doc->xpath('//e:Cube[@currency]') ?: [] as $cube) {
            $rates[] = new FetchedRate('EUR', (string) $cube['currency'], (string) $cube['rate']);
        }

        return $rates;
    }
}
