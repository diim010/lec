<?php

use Modules\Core\Domain\Money\Money;
use Modules\Marketing\Application\Data\CartLineData;
use Modules\Marketing\Application\Data\CartSnapshotData;
use Modules\Marketing\Domain\Services\PromotionConditionEvaluator;

function cart(array $overrides = []): CartSnapshotData
{
    return new CartSnapshotData(
        key: 'cart:test',
        subtotal: Money::ofMinor($overrides['minor'] ?? 500000, 'RUB'),
        lines: [
            new CartLineData(
                variantId: 1,
                productId: 10,
                categoryIds: [100, 200],
                quantity: '1',
                unitPrice: Money::ofMinor(500000, 'RUB'),
                lineTotal: Money::ofMinor(500000, 'RUB'),
            ),
        ],
        customerId: $overrides['customerId'] ?? 5,
        customerGroupId: $overrides['groupId'] ?? 2,
        channelId: $overrides['channelId'] ?? 1,
        segmentIds: $overrides['segmentIds'] ?? [7],
        couponCodes: $overrides['coupons'] ?? ['WELCOME'],
        attributes: $overrides['attributes'] ?? ['customer_type' => 'business', 'accepts_marketing' => true],
        isFirstOrder: $overrides['firstOrder'] ?? false,
    );
}

it('matches an empty condition set', function () {
    expect((new PromotionConditionEvaluator)->matches([], 'all', cart()))->toBeTrue();
});

it('matches all conditions in all-mode', function () {
    $conditions = [
        ['type' => 'cart_subtotal_min', 'value' => 400000],
        ['type' => 'customer_group_in', 'value' => [2]],
        ['type' => 'category_in', 'value' => [200]],
        ['type' => 'coupon_required', 'value' => ['WELCOME']],
    ];

    expect((new PromotionConditionEvaluator)->matches($conditions, 'all', cart()))->toBeTrue()
        ->and((new PromotionConditionEvaluator)->matches([...$conditions, ['type' => 'first_order', 'value' => true]], 'all', cart()))->toBeFalse();
});

it('matches any condition in any-mode', function () {
    $conditions = [
        ['type' => 'cart_subtotal_min', 'value' => 999999],
        ['type' => 'segment_in', 'value' => [7]],
    ];

    expect((new PromotionConditionEvaluator)->matches($conditions, 'any', cart()))->toBeTrue()
        ->and((new PromotionConditionEvaluator)->matches($conditions, 'all', cart()))->toBeFalse();
});

it('fails closed on unknown condition types', function (string $type) {
    expect((new PromotionConditionEvaluator)->matches([['type' => $type, 'value' => 'x']], 'all', cart()))->toBeFalse();
})->with(['unknown', 'cart_subtotal', 'SQL; DROP TABLE', '']);

it('rejects a cart that does not meet the threshold', function () {
    expect((new PromotionConditionEvaluator)->matches([['type' => 'cart_subtotal_min', 'value' => 600000]], 'all', cart()))->toBeFalse()
        ->and((new PromotionConditionEvaluator)->matches([['type' => 'cart_subtotal_max', 'value' => 600000]], 'all', cart()))->toBeTrue();
});

it('checks customer type and consent from the snapshot attributes', function () {
    $evaluator = new PromotionConditionEvaluator;

    expect($evaluator->matches([['type' => 'customer_type_in', 'value' => ['business']]], 'all', cart()))->toBeTrue()
        ->and($evaluator->matches([['type' => 'customer_type_in', 'value' => ['person']]], 'all', cart()))->toBeFalse()
        ->and($evaluator->matches([['type' => 'accepts_marketing', 'value' => true]], 'all', cart()))->toBeTrue()
        ->and($evaluator->matches([['type' => 'accepts_marketing', 'value' => false]], 'all', cart()))->toBeFalse();
});

it('respects the date window', function () {
    $evaluator = new PromotionConditionEvaluator;

    expect($evaluator->matches([['type' => 'date_window', 'value' => ['from' => '2020-01-01', 'to' => '2099-01-01']]], 'all', cart()))->toBeTrue()
        ->and($evaluator->matches([['type' => 'date_window', 'value' => ['to' => '2020-01-01']]], 'all', cart()))->toBeFalse();
});
