<?php

declare(strict_types=1);

namespace Modules\Marketing\Domain\Services;

use Modules\Marketing\Application\Data\CartLineData;
use Modules\Marketing\Application\Data\CartSnapshotData;

/**
 * Evaluates promotion conditions against a cart snapshot.
 * Unknown condition types fail closed (return false) so a misconfigured rule never grants a discount.
 */
final class PromotionConditionEvaluator
{
    /**
     * @param  list<array<string, mixed>>  $conditions
     */
    public function matches(array $conditions, string $matchMode, CartSnapshotData $cart): bool
    {
        if ($conditions === []) {
            return true;
        }

        $results = array_map(
            fn (array $condition): bool => $this->matchesOne($condition, $cart),
            $conditions,
        );

        return $matchMode === 'any' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }

    /**
     * @param  array<string, mixed>  $condition
     */
    private function matchesOne(array $condition, CartSnapshotData $cart): bool
    {
        $type = $condition['type'] ?? null;
        $value = $condition['value'] ?? null;

        return match ($type) {
            'cart_subtotal_min' => $cart->subtotal->minor >= (int) $value,
            'cart_subtotal_max' => $cart->subtotal->minor <= (int) $value,
            'customer_group_in' => $cart->customerGroupId !== null && in_array($cart->customerGroupId, $this->ids($value), true),
            'customer_type_in' => in_array((string) ($cart->attributes['customer_type'] ?? ''), $this->strings($value), true),
            'accepts_marketing' => (bool) ($cart->attributes['accepts_marketing'] ?? false) === (bool) $value,
            'channel_in' => $cart->channelId !== null && in_array($cart->channelId, $this->ids($value), true),
            'segment_in' => $this->ids($value) !== [] && array_intersect($this->ids($value), $cart->segmentIds) !== [],
            'product_in' => $this->anyLine($cart, fn ($line): bool => in_array($line->productId, $this->ids($value), true)),
            'category_in' => $this->anyLine($cart, fn ($line): bool => array_intersect($this->ids($value), $line->categoryIds) !== []),
            'coupon_required' => $this->anyCoupon($cart, $this->strings($value)),
            'first_order' => $cart->isFirstOrder === (bool) $value,
            'date_window' => $this->inDateWindow($value),
            default => false,
        };
    }

    /**
     * @return list<int>
     */
    private function ids(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map('intval', array_filter($value, static fn ($v): bool => is_int($v) || (is_string($v) && ctype_digit($v)))));
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_map('strval', $value)) : [];
    }

    /**
     * @param  callable(CartLineData): bool  $predicate
     */
    private function anyLine(CartSnapshotData $cart, callable $predicate): bool
    {
        foreach ($cart->lines as $line) {
            if ($predicate($line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $codes
     */
    private function anyCoupon(CartSnapshotData $cart, array $codes): bool
    {
        return $codes !== [] && array_intersect($codes, $cart->couponCodes) !== [];
    }

    private function inDateWindow(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        $now = now();
        $from = isset($value['from']) ? now()->parse((string) $value['from']) : null;
        $to = isset($value['to']) ? now()->parse((string) $value['to']) : null;

        return ($from === null || $now->greaterThanOrEqualTo($from))
            && ($to === null || $now->lessThanOrEqualTo($to));
    }
}
