<?php

use Modules\Core\Domain\Money\Money;
use Modules\Marketing\Application\Actions\EvaluatePromotions;
use Modules\Marketing\Application\Data\CartLineData;
use Modules\Marketing\Application\Data\CartSnapshotData;
use Modules\Marketing\Domain\Enums\PromotionStatus;
use Modules\Marketing\Domain\Models\Promotion;

function engineCart(int $minor = 100000): CartSnapshotData
{
    return new CartSnapshotData(
        key: 'cart:engine',
        subtotal: Money::ofMinor($minor, 'RUB'),
        lines: [new CartLineData(1, 10, [100], '1', Money::ofMinor($minor, 'RUB'), Money::ofMinor($minor, 'RUB'))],
        customerGroupId: 2,
        channelId: 1,
        segmentIds: [7],
    );
}

it('returns no adjustments when there are no active promotions', function () {
    Promotion::factory()->paused()->percentOff('10')->create();

    $result = EvaluatePromotions::make()->handle(engineCart());

    expect($result->adjustments)->toBeEmpty()
        ->and($result->discountTotal->minor)->toBe(0)
        ->and($result->appliedPromotionIds)->toBeEmpty();
});

it('applies a percent promotion and reports the breakdown', function () {
    $promotion = Promotion::factory()->percentOff('10')->create();

    $result = EvaluatePromotions::make()->handle(engineCart(100000));

    expect($result->adjustments)->toHaveCount(1)
        ->and($result->adjustments[0]->source)->toBe('promotion')
        ->and($result->adjustments[0]->promotionId)->toBe($promotion->id)
        ->and($result->discountTotal->minor)->toBe(10000)
        ->and($result->appliedPromotionIds)->toBe([$promotion->id])
        ->and($result->breakdown[0])->toContain($promotion->code, 'percent_off');
});

it('evaluates promotions in deterministic priority order', function () {
    Promotion::factory()->create(['code' => 'second', 'priority' => 20, 'is_stackable' => true, 'actions' => [['type' => 'percent_off', 'value' => '10']]]);
    Promotion::factory()->create(['code' => 'first', 'priority' => 10, 'is_stackable' => true, 'actions' => [['type' => 'percent_off', 'value' => '5']]]);

    $result = EvaluatePromotions::make()->handle(engineCart(100000));

    expect($result->breakdown[0])->toContain('first')
        ->and($result->breakdown[1])->toContain('second')
        ->and($result->discountTotal->minor)->toBe(15000);
});

it('stops after a promotion with stop_further_rules', function () {
    Promotion::factory()->create(['code' => 'first', 'priority' => 10, 'is_stackable' => true, 'stop_further_rules' => true, 'actions' => [['type' => 'percent_off', 'value' => '10']]]);
    Promotion::factory()->create(['code' => 'second', 'priority' => 20, 'is_stackable' => true, 'actions' => [['type' => 'percent_off', 'value' => '10']]]);

    $result = EvaluatePromotions::make()->handle(engineCart(100000));

    expect($result->appliedPromotionIds)->toHaveCount(1)
        ->and($result->breakdown[0])->toContain('first')
        ->and($result->discountTotal->minor)->toBe(10000);
});

it('does not stack a non-stackable promotion', function () {
    Promotion::factory()->create(['code' => 'first', 'priority' => 10, 'is_stackable' => true, 'actions' => [['type' => 'percent_off', 'value' => '10']]]);
    Promotion::factory()->create(['code' => 'exclusive', 'priority' => 20, 'is_stackable' => false, 'actions' => [['type' => 'percent_off', 'value' => '20']]]);

    $result = EvaluatePromotions::make()->handle(engineCart(100000));

    expect($result->appliedPromotionIds)->toHaveCount(1)
        ->and($result->breakdown)->not->toContain('exclusive:');
});

it('skips a fixed discount in another currency', function () {
    Promotion::factory()->create([
        'code' => 'eur-only',
        'actions' => [['type' => 'fixed_off', 'amounts' => ['EUR' => '5.00']]],
    ]);

    $result = EvaluatePromotions::make()->handle(engineCart(100000));

    expect($result->adjustments)->toBeEmpty()
        ->and($result->discountTotal->minor)->toBe(0);
});

it('supports free shipping without changing the amount', function () {
    Promotion::factory()->create([
        'code' => 'free-shipping',
        'actions' => [['type' => 'free_shipping']],
    ]);

    $result = EvaluatePromotions::make()->handle(engineCart(100000));

    expect($result->adjustments)->toHaveCount(1)
        ->and($result->adjustments[0]->freeShipping)->toBeTrue()
        ->and($result->discountTotal->minor)->toBe(0);
});

it('marks a dry run without changing the calculation', function () {
    Promotion::factory()->percentOff('10')->create();

    $real = EvaluatePromotions::make()->handle(engineCart(100000));
    $dry = EvaluatePromotions::make()->handle(engineCart(100000), dryRun: true);

    expect($dry->isDryRun)->toBeTrue()
        ->and($dry->discountTotal->minor)->toBe($real->discountTotal->minor)
        ->and($dry->breakdown)->toBe($real->breakdown);
});

it('honours the validity period', function () {
    Promotion::factory()->create([
        'code' => 'expired',
        'status' => PromotionStatus::Active,
        'valid_to' => now()->subDay(),
        'actions' => [['type' => 'percent_off', 'value' => '10']],
    ]);

    expect(EvaluatePromotions::make()->handle(engineCart())->adjustments)->toBeEmpty();
});
