<?php

declare(strict_types=1);

namespace Modules\Tax\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Tax\Domain\Enums\TaxRuleType;
use Modules\Tax\Domain\Models\TaxClass;
use Modules\Tax\Domain\Models\TaxRate;
use Modules\Tax\Domain\Models\TaxRule;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Domain\Models\TaxZoneMember;

/**
 * Demo tax setup: RU VAT 20/10/0 and EU VAT (DE, FR, IT, ES, NL, PL), plus the EU B2B reverse-charge rule.
 * Idempotent (natural keys); never touches rates it did not create.
 */
final class TaxSeeder extends Seeder
{
    public function run(): void
    {
        $classes = $this->classes();

        // [code, ru, en, country, validFrom, [class => rate]]
        foreach ([
            ['RU', 'Россия', 'Russia', 'RU', 'НДС', 'VAT', '2019-01-01', ['standard' => '20', 'reduced' => '10', 'zero' => '0', 'shipping' => '20']],
            ['DE', 'Германия', 'Germany', 'DE', 'НДС', 'VAT', '2021-01-01', ['standard' => '19', 'reduced' => '7', 'zero' => '0', 'shipping' => '19']],
            ['FR', 'Франция', 'France', 'FR', 'НДС', 'VAT', '2014-01-01', ['standard' => '20', 'reduced' => '5.5', 'zero' => '0', 'shipping' => '20']],
            ['IT', 'Италия', 'Italy', 'IT', 'НДС', 'VAT', '2013-10-01', ['standard' => '22', 'reduced' => '10', 'zero' => '0', 'shipping' => '22']],
            ['ES', 'Испания', 'Spain', 'ES', 'НДС', 'VAT', '2012-09-01', ['standard' => '21', 'reduced' => '10', 'zero' => '0', 'shipping' => '21']],
            ['NL', 'Нидерланды', 'Netherlands', 'NL', 'НДС', 'VAT', '2012-10-01', ['standard' => '21', 'reduced' => '9', 'zero' => '0', 'shipping' => '21']],
            ['PL', 'Польша', 'Poland', 'PL', 'НДС', 'VAT', '2011-01-01', ['standard' => '23', 'reduced' => '8', 'zero' => '0', 'shipping' => '23']],
        ] as [$code, $ru, $en, $country, $labelRu, $labelEn, $from, $rates]) {
            $zone = TaxZone::query()->updateOrCreate(['code' => $code], [
                'name' => ['ru' => $ru, 'en' => $en],
                'priority' => 0,
                'is_active' => true,
            ]);

            TaxZoneMember::query()->firstOrCreate(['zone_id' => $zone->id, 'country_code' => $country, 'region_code' => null, 'postcode_pattern' => null]);

            foreach ($rates as $classCode => $rate) {
                $rateCode = "{$code}_VAT_".str_replace('.', '_', $rate).($classCode === 'zero' ? '_ZERO' : '').($classCode === 'shipping' ? '_SHIPPING' : '');

                TaxRate::query()->firstOrCreate(['code' => $rateCode], [
                    'zone_id' => $zone->id,
                    'class_id' => $classes[$classCode]->id,
                    'name' => ['ru' => "{$labelRu} {$rate}%", 'en' => "{$labelEn} {$rate}%"],
                    'rate' => $rate,
                    'is_compound' => false,
                    'priority' => 0,
                    'valid_from' => $from,
                    'external_code' => null,
                ]);
            }
        }

        TaxRule::query()->updateOrCreate(['name' => 'EU B2B reverse charge'], [
            'type' => TaxRuleType::ReverseCharge,
            'conditions' => [
                'customer_type' => 'business',
                'tax_id_status' => 'valid',
                'seller_country_ne_buyer' => true,
                'both_in' => 'EU',
            ],
            'action' => ['rate' => '0', 'reverse_charge' => true],
            'legal_note' => [
                'en' => 'Reverse charge — Art. 196 Directive 2006/112/EC',
                'ru' => 'Обратное начисление налога (reverse charge) — ст. 196 Директивы 2006/112/EC',
            ],
            'priority' => 10,
            'stop_processing' => true,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, TaxClass>
     */
    private function classes(): array
    {
        $classes = [];

        foreach ([
            ['standard', 'standard', 'Стандартная ставка', 'Standard rate', true],
            ['reduced', 'reduced', 'Пониженная ставка', 'Reduced rate', false],
            ['zero', 'zero', 'Нулевая ставка', 'Zero rate', false],
            ['exempt', 'exempt', 'Освобождено от налога', 'Exempt', false],
            ['shipping', 'shipping', 'Доставка', 'Shipping', false],
        ] as [$code, $kind, $ru, $en, $default]) {
            $classes[$code] = TaxClass::query()->firstOrCreate(['code' => $code], [
                'name' => ['ru' => $ru, 'en' => $en],
                'kind' => $kind,
                'is_active' => true,
                'is_default' => $default && ! TaxClass::query()->where('is_default', true)->exists(),
            ]);
        }

        return $classes;
    }
}
