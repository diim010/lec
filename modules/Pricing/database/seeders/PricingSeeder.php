<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Localization\Domain\Contracts\ChannelDirectory;
use Modules\Pricing\Application\Actions\AssignPriceList;
use Modules\Pricing\Application\Actions\SavePriceRule;
use Modules\Pricing\Application\Actions\UpsertPrices;
use Modules\Pricing\Application\Data\AssignmentScope;
use Modules\Pricing\Domain\Enums\PriceListType;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceRule;

/**
 * Idempotent. The default retail lists (base currency plus EUR and USD, no assignments, so they are the
 * defaults) are reference data and always created when missing. Demo data for local and testing
 * environments only: wholesale lists with quantity tiers and assignments, explicit prices for every Catalog
 * variant and a couple of rules.
 */
final class PricingSeeder extends Seeder
{
    /** Demo exchange factors; real conversion is the auto_convert feature, these are explicit seed prices. */
    private const FACTORS = ['EUR' => 0.0094, 'USD' => 0.0102];

    public function run(): void
    {
        activity()->withoutLogging(function (): void {
            $base = app(CurrencyProvider::class)->base();

            $retail = [
                $base => $this->list('retail-'.strtolower($base), $base, ['ru' => "Розница {$base}", 'en' => "Retail {$base}"], PriceListType::Retail, 'inclusive', 0),
                'EUR' => $this->list('retail-eur', 'EUR', ['ru' => 'Розница EUR', 'en' => 'Retail EUR'], PriceListType::Retail, 'inclusive', 0),
                'USD' => $this->list('retail-usd', 'USD', ['ru' => 'Розница USD', 'en' => 'Retail USD'], PriceListType::Retail, 'inclusive', 0),
            ];

            if (! app()->environment(['local', 'testing'])) {
                return;
            }

            $wholesale = $this->list('wholesale-'.strtolower($base), $base, ['ru' => "Опт {$base}", 'en' => "Wholesale {$base}"], PriceListType::Wholesale, 'exclusive', 10, parent: $retail[$base]);
            $wholesaleEur = $this->list('wholesale-eur', 'EUR', ['ru' => 'Опт EUR (B2B-портал)', 'en' => 'Wholesale EUR (B2B portal)'], PriceListType::Wholesale, 'exclusive', 10, parent: $retail['EUR']);

            $this->seedPrices($retail, $wholesale, $wholesaleEur, $base);
            $this->seedAssignments($wholesale, $wholesaleEur);
            $this->seedRules($wholesale);
        });
    }

    /**
     * @param  array<string, string>  $name
     */
    private function list(string $code, string $currency, array $name, PriceListType $type, string $taxMode, int $priority, ?PriceList $parent = null): PriceList
    {
        return PriceList::query()->firstOrCreate(['code' => $code], [
            'name' => $name,
            'type' => $type,
            'currency' => $currency,
            'tax_mode' => $taxMode,
            'parent_id' => $parent?->id,
            'auto_convert' => false,
            'priority' => $priority,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, PriceList>  $retail
     */
    private function seedPrices(array $retail, PriceList $wholesale, PriceList $wholesaleEur, string $base): void
    {
        $variants = DB::table('catalog_product_variants')->whereNull('deleted_at')->orderBy('id')->get(['id', 'sku']);

        if ($variants->isEmpty()) {
            return;
        }

        $rows = ['retail' => [], 'wholesale' => [], 'wholesaleEur' => []];

        foreach ($variants as $variant) {
            $minor = $this->basePrice((string) $variant->sku);
            $id = (int) $variant->id;

            $rows['retail'][$base][] = ['variant_id' => $id, 'amount' => $minor, 'compare_at_amount' => $id % 5 === 0 ? (int) round($minor * 1.2, -2) : null];
            foreach (self::FACTORS as $currency => $factor) {
                $rows['retail'][$currency][] = ['variant_id' => $id, 'amount' => $this->ending((int) round($minor * $factor))];
            }

            foreach ([['1', 0.90], ['10', 0.85], ['50', 0.80]] as [$quantity, $ratio]) {
                $rows['wholesale'][] = ['variant_id' => $id, 'min_quantity' => $quantity, 'amount' => (int) round($minor * $ratio, -2)];
                $rows['wholesaleEur'][] = ['variant_id' => $id, 'min_quantity' => $quantity, 'amount' => $this->ending((int) round($minor * 0.0094 * $ratio))];
            }
        }

        foreach ($rows['retail'] as $currency => $list) {
            $this->upsert($retail[$currency], $list);
        }
        $this->upsert($wholesale, $rows['wholesale']);
        $this->upsert($wholesaleEur, $rows['wholesaleEur']);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function upsert(PriceList $list, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            UpsertPrices::make()->handle($list, $chunk);
        }
    }

    private function seedAssignments(PriceList $wholesale, PriceList $wholesaleEur): void
    {
        $groupId = DB::table('cust_customer_groups')->where('code', 'wholesale')->value('id');
        if ($groupId !== null) {
            AssignPriceList::make()->handle($wholesale, AssignmentScope::customerGroup((int) $groupId), 10);
        }

        $channel = app(ChannelDirectory::class)->findByCode('eu-b2b');
        if ($channel !== null) {
            AssignPriceList::make()->handle($wholesaleEur, AssignmentScope::channel($channel->id), 10);
        }
    }

    private function seedRules(PriceList $wholesale): void
    {
        $rules = [
            [
                'name' => 'Опт: дополнительная скидка за объём',
                'price_list_id' => $wholesale->id,
                'conditions' => ['min_quantity' => '100'],
                'action' => ['type' => 'tier_table', 'tiers' => [['min_qty' => '100', 'percent' => '3'], ['min_qty' => '500', 'percent' => '5']]],
                'priority' => 10,
                'is_active' => true,
            ],
            [
                'name' => 'Весенняя распродажа −10 % (пример, выключено)',
                'price_list_id' => null,
                'conditions' => [],
                'action' => ['type' => 'percent_off', 'value' => '10'],
                'priority' => 20,
                'is_active' => false,
            ],
        ];

        foreach ($rules as $attributes) {
            $existing = PriceRule::query()->where('name', $attributes['name'])->first();

            if ($existing === null) {
                SavePriceRule::make()->handle(null, $attributes);
            }
        }
    }

    /**
     * Deterministic demo price in minor units, 500.00–9 990.00 in steps of 10.00.
     */
    private function basePrice(string $sku): int
    {
        return (50 + crc32($sku) % 950) * 1000;
    }

    /**
     * "Psychological" ending: round the minor amount up to the next ...99.
     */
    private function ending(int $minor): int
    {
        $target = $minor - ($minor % 100) + 99;

        return max(99, $target < $minor ? $target + 100 : $target);
    }
}
