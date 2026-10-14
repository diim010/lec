<?php

declare(strict_types=1);

namespace Modules\Pricing\Application\Calculation;

use Modules\Pricing\Application\Data\PriceCalculation;
use Modules\Pricing\Application\Data\PriceRuleData;

/**
 * Evaluates price rule conditions (all given conditions must hold; empty = always).
 */
final class RuleMatcher
{
    public static function matches(PriceRuleData $rule, PriceCalculation $calculation): bool
    {
        if ($rule->priceListId !== null && $rule->priceListId !== $calculation->list->id) {
            return false;
        }

        $conditions = $rule->conditions;
        $context = $calculation->context;

        if (! self::in($conditions['customer_group_ids'] ?? [], $context->customerGroupId)
            || ! self::in($conditions['channel_ids'] ?? [], $context->channelId)) {
            return false;
        }

        $minQuantity = $conditions['min_quantity'] ?? null;
        if (is_numeric($minQuantity) && ! Quantity::atLeast($calculation->request->quantity, (string) $minQuantity)) {
            return false;
        }

        if (! $rule->needsCatalogFacts()) {
            return true;
        }

        $facts = $calculation->data->variantFacts($calculation->request->variantId);
        if ($facts === null) {
            return false;
        }

        if (! self::in($conditions['product_ids'] ?? [], $facts->productId) || ! self::in($conditions['brand_ids'] ?? [], $facts->brandId)) {
            return false;
        }

        $categories = array_map('intval', (array) ($conditions['category_ids'] ?? []));

        return $categories === [] || array_intersect($categories, $facts->categoryIds) !== [];
    }

    /**
     * @param  array<mixed>  $allowed
     */
    private static function in(array $allowed, ?int $value): bool
    {
        return $allowed === [] || ($value !== null && in_array($value, array_map('intval', $allowed), true));
    }
}
