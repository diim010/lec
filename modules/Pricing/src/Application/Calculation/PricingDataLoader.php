<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Contracts\ExchangeRateRepository;
use Modules\Pricing\Application\Data\PriceListData;
use Modules\Pricing\Application\Data\PriceRow;
use Modules\Pricing\Application\Data\PriceRuleData;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceRule;

/**
 * Loads everything a priceMany() call needs with a constant number of queries: the fallback
 * chain of the selected list (one query per hop), all effective tier rows of the requested
 * variants (one query) and the applicable rules (one query).
 */
final class PricingDataLoader
{
    private const MAX_CHAIN_HOPS = 6;

    public function __construct(
        private readonly ProductCatalog $catalog,
        private readonly ExchangeRateRepository $rates,
        private readonly CurrencyConverter $converter,
        private readonly CurrencyProvider $currencies,
    ) {}

    /**
     * @param  list<int>  $variantIds
     */
    public function load(PriceListData $selected, array $variantIds): PricingDataSet
    {
        $at = CarbonImmutable::now();
        $variantIds = array_values(array_unique($variantIds));

        $models = $this->loadLists($selected->id);
        $chain = $this->buildChain($selected, $models);

        return new PricingDataSet(
            chains: [$selected->id => $chain],
            rows: $this->loadRows(array_map(fn (PriceListData $l): int => $l->id, $chain), $variantIds, $at),
            rules: $this->loadRules($selected->id, $at),
            variantIds: $variantIds,
            at: $at,
            catalog: $this->catalog,
            rateRepository: $this->rates,
            converter: $this->converter,
            currencies: $this->currencies,
        );
    }

    /**
     * Selected list plus every parent / conversion source reachable from it (one query per hop).
     *
     * @return array<int, PriceList>
     */
    private function loadLists(int $selectedId): array
    {
        $models = [];
        $pending = [$selectedId];

        for ($hop = 0; $hop < self::MAX_CHAIN_HOPS && $pending !== []; $hop++) {
            $found = PriceList::query()->effective()->whereKey($pending)->get()->keyBy('id');
            $next = [];

            foreach ($found as $id => $list) {
                $models[$id] = $list;
                foreach ([$list->parent_id, $list->sourcePriceListId()] as $related) {
                    if ($related !== null && ! isset($models[$related])) {
                        $next[] = $related;
                    }
                }
            }

            $pending = array_values(array_unique($next));
        }

        return $models;
    }

    /**
     * @param  array<int, PriceList>  $models
     * @return list<PriceListData>
     */
    private function buildChain(PriceListData $selected, array $models): array
    {
        $chain = [$selected];
        $seen = [$selected->id => true];

        $follow = function (?int $id) use (&$chain, &$seen, $models): void {
            while ($id !== null && isset($models[$id]) && ! isset($seen[$id])) {
                $seen[$id] = true;
                $chain[] = PriceListMapper::toData($models[$id]);
                $id = $models[$id]->parent_id;
            }
        };

        $follow($selected->parentId);
        if ($selected->autoConvert) {
            $follow($selected->sourcePriceListId);
        }

        return $chain;
    }

    /**
     * @param  list<int>  $listIds
     * @param  list<int>  $variantIds
     * @return array<int, array<int, list<PriceRow>>>
     */
    private function loadRows(array $listIds, array $variantIds, DateTimeImmutable $at): array
    {
        if ($variantIds === []) {
            return [];
        }

        $rows = [];
        $money = fn (int|string $minor, string $currency) => Money::ofMinor((int) $minor, $currency, $this->currencies->decimals($currency));

        Price::query()
            ->whereIn('price_list_id', $listIds)
            ->whereIn('variant_id', $variantIds)
            ->effective($at)
            ->orderBy('min_quantity')
            ->get(['price_list_id', 'variant_id', 'min_quantity', 'price_amount', 'compare_at_amount', 'currency'])
            ->each(function (Price $price) use (&$rows, $money): void {
                $currency = (string) $price->getRawOriginal('currency');
                $rows[(int) $price->price_list_id][(int) $price->variant_id][] = new PriceRow(
                    listId: (int) $price->price_list_id,
                    minQuantity: (string) $price->min_quantity,
                    price: $money($price->getRawOriginal('price_amount'), $currency),
                    compareAt: ($compare = $price->getRawOriginal('compare_at_amount')) === null ? null : $money($compare, $currency),
                );
            });

        return $rows;
    }

    /**
     * @return list<PriceRuleData>
     */
    private function loadRules(int $listId, DateTimeImmutable $at): array
    {
        return PriceRule::query()
            ->effective($at)
            ->where(fn ($q) => $q->whereNull('price_list_id')->orWhere('price_list_id', $listId))
            ->get()
            ->map(fn (PriceRule $rule): PriceRuleData => new PriceRuleData(
                id: $rule->id,
                publicId: $rule->public_id,
                name: $rule->name,
                priceListId: $rule->price_list_id,
                conditions: $rule->conditions,
                action: $rule->action,
                priority: $rule->priority,
                stopProcessing: $rule->stop_processing,
            ))
            ->values()
            ->all();
    }
}
