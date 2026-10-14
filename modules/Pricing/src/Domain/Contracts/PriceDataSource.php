<?php

declare(strict_types=1);

namespace Modules\Pricing\Domain\Contracts;

use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Exceptions\ExchangeRateNotFound;
use Modules\Pricing\Application\Data\PriceListData;
use Modules\Pricing\Application\Data\PriceRow;
use Modules\Pricing\Application\Data\PriceRuleData;
use Modules\Pricing\Application\Data\VariantFacts;

/**
 * Everything pipeline stages may read. Implemented once per priceMany() call over data loaded in
 * bulk, so stages never query the database per line.
 */
interface PriceDataSource
{
    /**
     * Fallback chain of a list: itself, its parents, then (auto_convert) the conversion source and its parents.
     *
     * @return list<PriceListData>
     */
    public function chain(PriceListData $list): array;

    /**
     * Effective tiers of a variant in a list, ascending by min quantity.
     *
     * @return list<PriceRow>
     */
    public function rows(int $listId, int $variantId): array;

    /**
     * Rules that may apply to the selected list (own + global), in evaluation order.
     *
     * @return list<PriceRuleData>
     */
    public function rules(): array;

    public function variantFacts(int $variantId): ?VariantFacts;

    /**
     * @throws ExchangeRateNotFound
     */
    public function rate(string $from, string $to): ExchangeRateSnapshot;

    public function convert(Money $money, ExchangeRateSnapshot $rate): Money;

    public function money(int $minor, string $currency): Money;

    /**
     * Cash rounding of the currency (CHF 0.05 ...); identity for currencies without a step.
     */
    public function roundCash(Money $money): Money;
}
