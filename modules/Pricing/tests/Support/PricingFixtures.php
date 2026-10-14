<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Support;

use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Domain\Models\ExchangeRate;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;

/**
 * Deterministic builders for pricing tests (no random data in assertions).
 */
final class PricingFixtures
{
    public static function variant(string $sku = 'SKU-1'): ProductVariant
    {
        $product = Product::factory()->active()->configure()->create(['sku' => $sku]);

        return ProductVariant::query()->where('product_id', $product->id)->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function list(string $code, string $currency = 'RUB', array $attributes = []): PriceList
    {
        return PriceList::factory()->create(['code' => $code, 'currency' => $currency, ...$attributes]);
    }

    public static function price(PriceList $list, ProductVariant $variant, int $minor, string $minQuantity = '1', ?int $compareAt = null): Price
    {
        return Price::factory()->create([
            'price_list_id' => $list->id,
            'variant_id' => $variant->id,
            'min_quantity' => $minQuantity,
            'price' => Money::ofMinor($minor, $list->currency),
            'compare_at' => $compareAt === null ? null : Money::ofMinor($compareAt, $list->currency),
        ]);
    }

    /**
     * @param  array<string, int|null>  $scope  channel_id / customer_group_id / customer_id / company_id
     */
    public static function assign(PriceList $list, array $scope, int $priority = 0): PriceListAssignment
    {
        return PriceListAssignment::factory()->create([
            'price_list_id' => $list->id,
            'channel_id' => null,
            ...$scope,
            'priority' => $priority,
        ]);
    }

    public static function rate(string $base, string $quote, string $rate): void
    {
        ExchangeRate::query()->updateOrCreate(
            ['base_currency' => $base, 'quote_currency' => $quote, 'source' => 'manual', 'valid_from' => now()->startOfDay()],
            ['rate' => $rate],
        );
    }

    public static function context(string $currency = 'RUB', ?int $channelId = null, ?int $groupId = null, ?int $customerId = null, ?int $companyId = null): CommerceContext
    {
        return new CommerceContext(
            locale: 'en',
            currency: $currency,
            channelId: $channelId,
            customerId: $customerId,
            customerGroupId: $groupId,
            companyId: $companyId,
        );
    }
}
