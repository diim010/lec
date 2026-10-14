<?php

use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\VariantPlanStatus;
use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;
use Modules\Catalog\Domain\Services\CombinationPlanner;
use Modules\Catalog\Domain\Services\ConditionEvaluator;
use Modules\Catalog\Domain\Services\OptionRuleEngine;
use Modules\Catalog\Domain\ValueObjects\CombinationHash;
use Modules\Catalog\Tests\Support\OptionFixtures as F;

beforeEach(function () {
    $conditions = new ConditionEvaluator;
    $this->planner = new CombinationPlanner(new OptionRuleEngine($conditions), $conditions);
    $this->variantOptions = [F::apparel()[0], F::apparel()[1]]; // color(3) × size(3)
});

it('builds the full cartesian product in option order', function () {
    $plan = $this->planner->plan($this->variantOptions, [], locale: 'en');

    expect($plan)->toHaveCount(9)
        ->and($plan[0]->valueCodes)->toBe(['color' => 'red', 'size' => 's'])
        ->and($plan[1]->valueCodes)->toBe(['color' => 'red', 'size' => 'm'])
        ->and($plan[8]->valueCodes)->toBe(['color' => 'green', 'size' => 'l'])
        ->and($plan[4]->label)->toBe('Blue · M')
        ->and(collect($plan)->every(fn ($c) => $c->status === VariantPlanStatus::New))->toBeTrue()
        ->and(collect($plan)->pluck('hash')->unique())->toHaveCount(9);
});

it('prunes combinations forbidden by excludes rules and explains why', function () {
    $rules = [
        F::rule(OptionRuleType::Excludes, ['option' => 'color', 'in' => ['red']], 'size', ['s'], ['en' => 'No red S']),
        F::rule(OptionRuleType::Excludes, ['option' => 'color', 'in' => ['green']], 'size', ['s', 'm']),
    ];

    $plan = collect($this->planner->plan($this->variantOptions, $rules, locale: 'en'));
    $excluded = $plan->where('status', VariantPlanStatus::Excluded);

    expect($plan->where('status', VariantPlanStatus::New))->toHaveCount(9 - 3)
        ->and($excluded->pluck('label')->all())->toBe(['Red · S', 'Green · S', 'Green · M'])
        ->and($excluded->first()->reason)->toBe('No red S');
});

it('ignores rules that mention options which do not define variants', function () {
    $rules = [F::rule(OptionRuleType::Excludes, ['option' => 'material', 'in' => ['metal']], 'size', ['s'])];

    expect(collect($this->planner->plan($this->variantOptions, $rules, locale: 'en'))->where('status', VariantPlanStatus::Excluded))->toBeEmpty();
});

it('refuses runaway combination counts', function () {
    $many = array_map(fn ($i) => F::option("o{$i}", OptionType::Select, ['a', 'b', 'c', 'd', 'e', 'f']), range(1, 6)); // 6^6 = 46656

    $this->planner->plan($many, []);
})->throws(CatalogRuleViolation::class);

it('hashes combinations independent of order and value-set identity', function () {
    expect(CombinationHash::of([3, 1, 2]))->toBe(CombinationHash::of([1, 2, 3]))
        ->and(CombinationHash::of([1, 2]))->not->toBe(CombinationHash::of([1, 3]))
        ->and(CombinationHash::empty())->toBe(hash('sha256', ''));
});

it('returns nothing without variant options', function () {
    expect($this->planner->plan([], []))->toBe([]);
});
