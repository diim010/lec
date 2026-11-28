<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use DateTimeImmutable;
use Modules\Catalog\Application\Data\VariantData;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Money\ExchangeRateSnapshot;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Contracts\CurrencyConverter;
use Modules\Localization\Domain\Contracts\ExchangeRateRepository;
use Modules\Pricing\Application\Data\PriceListData;
use Modules\Pricing\Application\Data\PriceRow;
use Modules\Pricing\Application\Data\PriceRuleData;
use Modules\Pricing\Application\Data\VariantFacts;
use Modules\Pricing\Domain\Contracts\PriceDataSource;

/**
 * Per-call data bag built by PricingDataLoader: rows and rules were loaded in bulk up front;
 * facts about products and exchange rates are fetched lazily, once per product / currency pair.
 */
final class PricingDataSet implements PriceDataSource
{
    /** @var array<int, ?VariantFacts> */
    private array $facts = [];

    /** @var array<int, VariantData>|null */
    private ?array $variants = null;

    /** @var array<int, array{int, list<int>}> productId => [brandId, categoryIds] */
    private array $products = [];

    /** @var array<string, ExchangeRateSnapshot> */
    private array $rates = [];

    /** @var array<string, int> */
    private array $decimals = [];

    /** @var array<string, int|null> */
    private array $cashSteps = [];

    /**
     * @param  array<int, list<PriceListData>>  $chains  list id => fallback chain
     * @param  array<int, array<int, list<PriceRow>>>  $rows  list id => variant id => tiers
     * @param  list<PriceRuleData>  $rules
     * @param  list<int>  $variantIds
     */
    public function __construct(
        private readonly array $chains,
        private readonly array $rows,
        private readonly array $rules,
        private readonly array $variantIds,
        private readonly DateTimeImmutable $at,
        private readonly ProductCatalog $catalog,
        private readonly ExchangeRateRepository $rateRepository,
        private readonly CurrencyConverter $converter,
        private readonly CurrencyProvider $currencies,
    ) {}

    public function chain(PriceListData $list): array
    {
        return $this->chains[$list->id] ?? [$list];
    }

    public function rows(int $listId, int $variantId): array
    {
        return $this->rows[$listId][$variantId] ?? [];
    }

    public function rules(): array
    {
        return $this->rules;
    }

    public function variantFacts(int $variantId): ?VariantFacts
    {
        if (array_key_exists($variantId, $this->facts)) {
            return $this->facts[$variantId];
        }

        $this->variants ??= $this->catalog->findVariants($this->variantIds);
        $variant = $this->variants[$variantId] ?? null;

        if ($variant === null) {
            return $this->facts[$variantId] = null;
        }

        if (! isset($this->products[$variant->productId])) {
            $product = $this->catalog->findProduct($variant->productId);
            $this->products[$variant->productId] = [
                $product?->brandId,
                $this->catalog->categoryIdsWithAncestors($variant->productId),
            ];
        }

        [$brandId, $categoryIds] = $this->products[$variant->productId];

        return $this->facts[$variantId] = new VariantFacts($variantId, $variant->productId, $brandId, $categoryIds);
    }

    public function rate(string $from, string $to): ExchangeRateSnapshot
    {
        return $this->rates["{$from}>{$to}"] ??= $this->rateRepository->rateAt($from, $to, $this->at);
    }

    public function convert(Money $money, ExchangeRateSnapshot $rate): Money
    {
        return $this->converter->convertWith($money, $rate);
    }

    public function money(int $minor, string $currency): Money
    {
        return Money::ofMinor($minor, $currency, $this->decimals[$currency] ??= $this->currencies->decimals($currency));
    }

    public function roundCash(Money $money): Money
    {
        $step = array_key_exists($money->currency, $this->cashSteps) ? $this->cashSteps[$money->currency] : $this->cashSteps[$money->currency] = $this->probeCashStep($money);

        return $step === 1 ? $money : $this->converter->round($money, cash: true);
    }

    /**
     * CurrencyConverter hides the step, so find it once per currency: the smallest positive minor
     * amount that survives cash rounding unchanged IS the step (1 = no cash rounding).
     */
    private function probeCashStep(Money $money): ?int
    {
        for ($minor = 1; $minor <= 25; $minor++) {
            $probe = Money::ofMinor($minor, $money->currency, $money->scale);

            if ($this->converter->round($probe, cash: true)->minor === $minor) {
                return $minor;
            }
        }

        return null;
    }
}
