<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Core\Application\Action;
use Modules\Core\Domain\Contracts\CurrencyProvider;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Domain\Money\Money;
use Modules\Pricing\Application\Calculation\Quantity;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;

/**
 * Creates or updates ONE explicit price (tier) of a variant. The price takes the list's currency;
 * a tier cannot overlap another row of the same variant/list/min quantity in time.
 */
final class SavePrice extends Action
{
    public function __construct(
        private readonly ProductCatalog $catalog,
        private readonly CurrencyProvider $currencies,
    ) {}

    /**
     * @param  array<string, mixed>  $data  variant_id (internal), min_quantity, amount, compare_at_amount (minor units), valid_from, valid_to
     */
    public function handle(PriceList $list, ?Price $price, array $data): Price
    {
        $price ??= new Price;

        $variantId = (int) ($data['variant_id'] ?? $price->variant_id);
        $quantity = (string) ($data['min_quantity'] ?? ($price->exists ? $price->min_quantity : '1'));
        $from = array_key_exists('valid_from', $data) ? $this->date($data['valid_from']) : $price->valid_from;
        $to = array_key_exists('valid_to', $data) ? $this->date($data['valid_to']) : $price->valid_to;

        $this->assertVariantExists($variantId);
        $this->assertQuantity($quantity);

        if ($from !== null && $to !== null && $to->lessThanOrEqualTo($from)) {
            throw new DomainRuleViolation(__('pricing::errors.period'), 'price-period', 422);
        }

        $amount = (int) ($data['amount'] ?? $price->getRawOriginal('price_amount'));
        $compare = array_key_exists('compare_at_amount', $data) ? $data['compare_at_amount'] : $price->getRawOriginal('compare_at_amount');
        $this->assertAmount($amount);
        $compare !== null && $this->assertAmount((int) $compare);

        return DB::transaction(function () use ($list, $price, $variantId, $quantity, $from, $to, $amount, $compare): Price {
            PriceList::query()->whereKey($list->id)->lockForUpdate()->first();

            $overlaps = Price::query()
                ->where('price_list_id', $list->id)->where('variant_id', $variantId)->where('min_quantity', $quantity)
                ->when($price->exists, fn ($q) => $q->whereKeyNot($price->id))
                ->when($to !== null, fn ($q) => $q->where(fn ($inner) => $inner->whereNull('valid_from')->orWhere('valid_from', '<', $to)))
                ->when($from !== null, fn ($q) => $q->where(fn ($inner) => $inner->whereNull('valid_to')->orWhere('valid_to', '>', $from)))
                ->exists();

            if ($overlaps) {
                throw new DomainRuleViolation(__('pricing::errors.price_overlap'), 'price-overlap', 409);
            }

            $scale = $this->currencies->decimals($list->currency);
            $price->fill([
                'price_list_id' => $list->id,
                'variant_id' => $variantId,
                'min_quantity' => $quantity,
                'price' => Money::ofMinor($amount, $list->currency, $scale),
                'compare_at' => $compare === null ? null : Money::ofMinor((int) $compare, $list->currency, $scale),
                'valid_from' => $from,
                'valid_to' => $to,
            ])->save();

            return $price;
        });
    }

    private function assertVariantExists(int $variantId): void
    {
        if ($this->catalog->findVariant($variantId) === null) {
            throw new DomainRuleViolation(__('pricing::errors.variant_missing'), 'price-variant-missing', 422);
        }
    }

    private function assertQuantity(string $quantity): void
    {
        if (! Quantity::isValid($quantity)) {
            throw new DomainRuleViolation(__('pricing::errors.min_quantity'), 'price-min-quantity', 422);
        }
    }

    private function assertAmount(int $amount): void
    {
        if ($amount < 0 || $amount > 9_000_000_000_000_000) {
            throw new DomainRuleViolation(__('pricing::errors.amount_range'), 'price-amount', 422);
        }
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value);
        } catch (\Throwable) {
            throw new DomainRuleViolation(__('pricing::errors.period'), 'price-period', 422);
        }
    }
}
