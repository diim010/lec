<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Data\OptionPriceModifier;
use Modules\Catalog\Domain\Enums\PriceModifierType;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Core\Domain\Money\Money;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Pricing\Application\Data\PriceRequest;
use Modules\Pricing\Domain\Contracts\PriceListResolver;
use Modules\Pricing\Domain\Contracts\PriceResolver;
use Modules\Pricing\Domain\Exceptions\PriceNotFound;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Tests\Support\PricingFixtures as F;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->resolver = app(PriceResolver::class);
    $this->variant = F::variant();
    $this->retail = F::list('retail-rub');
    F::price($this->retail, $this->variant, 100000);

    $this->price = fn (string $qty = '1', $ctx = null, array $modifiers = []) => $this->resolver->price(
        new PriceRequest('line', $this->variant->id, $qty, $modifiers),
        $ctx ?? F::context(),
    );
});

describe('price list resolution', function () {
    it('falls back to the default retail list without assignments', function () {
        $result = ($this->price)();

        expect($result->unitPrice->minor)->toBe(100000)
            ->and($result->priceListId)->toBe($this->retail->id)
            ->and($result->converted)->toBeFalse()
            ->and($result->rate)->toBeNull();
    });

    it('prefers company over customer over group over channel, then priority', function () {
        $channel = F::list('channel-rub');
        $group = F::list('group-rub');
        $groupHigh = F::list('group-high-rub');
        $customer = F::list('customer-rub', attributes: ['type' => 'customer']);
        $company = F::list('company-rub', attributes: ['type' => 'contract']);
        foreach ([[$channel, 90000], [$group, 80000], [$groupHigh, 78000], [$customer, 60000], [$company, 50000]] as [$list, $minor]) {
            F::price($list, $this->variant, $minor);
        }
        F::assign($channel, ['channel_id' => 1]);
        F::assign($group, ['customer_group_id' => 7], priority: 1);
        F::assign($groupHigh, ['customer_group_id' => 7], priority: 5);
        F::assign($customer, ['customer_id' => 3]);
        F::assign($company, ['company_id' => 9]);

        $minor = fn ($ctx) => ($this->price)('1', $ctx)->unitPrice->minor;

        expect($minor(F::context(channelId: 1)))->toBe(90000)
            ->and($minor(F::context(channelId: 1, groupId: 7)))->toBe(78000)      // group beats channel, higher priority wins
            ->and($minor(F::context(channelId: 1, groupId: 7, customerId: 3)))->toBe(60000)
            ->and($minor(F::context(channelId: 1, groupId: 7, customerId: 3, companyId: 9)))->toBe(50000)
            ->and($minor(F::context(channelId: 2, groupId: 99)))->toBe(100000);   // nothing matches: default list
    });

    it('ignores inactive, expired and future lists', function () {
        $inactive = F::list('inactive-rub', attributes: ['is_active' => false]);
        $expired = F::list('expired-rub', attributes: ['valid_to' => now()->subDay()]);
        $future = F::list('future-rub', attributes: ['valid_from' => now()->addDay()]);
        foreach ([$inactive, $expired, $future] as $list) {
            F::price($list, $this->variant, 10);
            F::assign($list, ['customer_group_id' => 7]);
        }

        expect(($this->price)('1', F::context(groupId: 7))->priceListId)->toBe($this->retail->id);
    });

    it('prefers an assigned list in the context currency', function () {
        $eurGroup = F::list('group-eur', 'EUR');
        F::price($eurGroup, $this->variant, 1111);
        F::assign($eurGroup, ['customer_group_id' => 7]);

        $result = ($this->price)('1', F::context('EUR', groupId: 7));

        expect($result->priceListId)->toBe($eurGroup->id)->and($result->unitPrice->minor)->toBe(1111)->and($result->converted)->toBeFalse();
    });

    it('exposes the chosen list through PriceListResolver', function () {
        $data = app(PriceListResolver::class)->resolve(F::context());

        expect($data->id)->toBe($this->retail->id)->and($data->currency)->toBe('RUB')->and($data->taxMode->value)->toBe('inclusive');
    });

    it('fails clearly when the installation has no list at all', function () {
        $this->retail->delete();

        expect(fn () => ($this->price)())->toThrow(Modules\Core\Domain\Exceptions\DomainRuleViolation::class);
    });

    it('takes missing prices from the parent list', function () {
        $child = F::list('child-rub', attributes: ['parent_id' => $this->retail->id, 'type' => 'wholesale']);
        F::assign($child, ['customer_group_id' => 7]);
        $other = F::variant('OTHER');
        F::price($child, $other, 42000);

        $own = $this->resolver->price(new PriceRequest('x', $other->id), F::context(groupId: 7));
        $inherited = ($this->price)('1', F::context(groupId: 7));

        expect($own->unitPrice->minor)->toBe(42000)
            ->and($inherited->unitPrice->minor)->toBe(100000)
            ->and($inherited->priceListId)->toBe($child->id);
    });
});

describe('tiers and validity', function () {
    it('picks the tier with the highest minimum quantity not above the quantity', function () {
        F::price($this->retail, $this->variant, 90000, '10');
        F::price($this->retail, $this->variant, 80000, '50');

        $unit = fn (string $qty) => ($this->price)($qty)->unitPrice->minor;

        expect($unit('1'))->toBe(100000)
            ->and($unit('9.9999'))->toBe(100000)
            ->and($unit('10'))->toBe(90000)
            ->and($unit('49'))->toBe(90000)
            ->and($unit('50'))->toBe(80000)
            ->and($unit('100000'))->toBe(80000);
    });

    it('rejects non-numeric and non-positive quantities', function () {
        foreach (['0', '-1', 'abc', '1e3', '', '1.23456'] as $bad) {
            expect(fn () => ($this->price)($bad))->toThrow(Modules\Core\Domain\Exceptions\DomainRuleViolation::class);
        }
    });

    it('honours validity windows of single prices', function () {
        $variant = F::variant('WINDOW');
        $list = $this->retail;
        $base = ['price_list_id' => $list->id, 'variant_id' => $variant->id, 'min_quantity' => '1'];
        Modules\Pricing\Domain\Models\Price::factory()->create([...$base, 'price' => Money::ofMinor(70000, 'RUB'), 'valid_to' => now()->addDay()]);
        Modules\Pricing\Domain\Models\Price::factory()->create([...$base, 'price' => Money::ofMinor(120000, 'RUB'), 'valid_from' => now()->addDay()]);

        $now = $this->resolver->price(new PriceRequest('w', $variant->id), F::context());
        $this->travel(2)->days();
        $later = $this->resolver->price(new PriceRequest('w', $variant->id), F::context());

        expect($now->unitPrice->minor)->toBe(70000)->and($later->unitPrice->minor)->toBe(120000);
    });

    it('carries compare-at prices and drops them when not above the unit price', function () {
        F::price($this->retail, $this->variant, 80000, '10', compareAt: 120000);
        $variant = F::variant('LOWCOMPARE');
        F::price($this->retail, $variant, 5000, compareAt: 4000);

        expect(($this->price)('10')->compareAtPrice?->minor)->toBe(120000)
            ->and(($this->price)('1')->compareAtPrice)->toBeNull()
            ->and($this->resolver->price(new PriceRequest('c', $variant->id), F::context())->compareAtPrice)->toBeNull();
    });

    it('throws PriceNotFound for an unpriced variant and omits it from priceMany', function () {
        $unpriced = F::variant('NOPRICE');

        expect(fn () => $this->resolver->price(new PriceRequest('n', $unpriced->id), F::context()))->toThrow(PriceNotFound::class);

        $many = $this->resolver->priceMany([new PriceRequest('ok', $this->variant->id), new PriceRequest('missing', $unpriced->id)], F::context());
        expect(array_keys($many))->toBe(['ok']);
    });
});

describe('option modifiers', function () {
    $fixed = fn (int $minor, string $currency = 'RUB') => new OptionPriceModifier('size', 'l', PriceModifierType::Fixed, Money::ofMinor($minor, $currency));
    $percent = fn (string $p) => new OptionPriceModifier('material', 'organic', PriceModifierType::Percent, null, $p);

    it('adds fixed amounts and percentages of the base price without compounding', function () use ($fixed, $percent) {
        expect(($this->price)('1', null, [$fixed(30000)])->unitPrice->minor)->toBe(130000)
            ->and(($this->price)('1', null, [$percent('10')])->unitPrice->minor)->toBe(110000)
            ->and(($this->price)('1', null, [$percent('10'), $percent('10'), $fixed(30000)])->unitPrice->minor)->toBe(150000);
    });

    it('applies percent modifiers to the tier price and never goes negative', function () use ($fixed, $percent) {
        F::price($this->retail, $this->variant, 50000, '10');

        expect(($this->price)('10', null, [$percent('10')])->unitPrice->minor)->toBe(55000)
            ->and(($this->price)('1', null, [$fixed(-500000)])->unitPrice->minor)->toBe(0);
    });

    it('keeps modifiers in the context currency when the price had to be converted', function () use ($fixed, $percent) {
        // 1000.00 RUB -> 9.40 EUR at 0.0094; percent applies before conversion (1100.00 RUB -> 10.34 EUR), fixed after.
        $result = ($this->price)('1', F::context('EUR'), [$percent('10'), $fixed(500, 'EUR')]);

        expect($result->unitPrice->currency)->toBe('EUR')->and($result->unitPrice->minor)->toBe(1034 + 500)->and($result->converted)->toBeTrue();
    });
});

describe('currency fallback and rounding', function () {
    it('auto-converts from the source list with markup and a price ending', function () {
        $eur = F::list('retail-eur', 'EUR', ['tax_mode' => 'exclusive']);
        $eur->update(['auto_convert' => true, 'conversion' => [
            'source_price_list_id' => $this->retail->id, 'markup_percent' => '2.5', 'rounding' => ['strategy' => 'ending', 'ending' => 99],
        ]]);

        $result = ($this->price)('1', F::context('EUR'));

        // 9.40 EUR + 2.5 % = 9.64 -> next price ending .99
        expect($result->unitPrice->minor)->toBe(999)
            ->and($result->unitPrice->currency)->toBe('EUR')
            ->and($result->converted)->toBeTrue()
            ->and($result->rate?->rate)->toBe('0.0094')
            ->and($result->rate?->base)->toBe('RUB')
            ->and($result->priceListId)->toBe($eur->id)
            ->and($result->taxMode->value)->toBe('exclusive');
    });

    it('prefers an explicit price in the target list over conversion', function () {
        $eur = F::list('retail-eur', 'EUR');
        $eur->update(['auto_convert' => true, 'conversion' => ['source_price_list_id' => $this->retail->id]]);
        F::price($eur, $this->variant, 1250);

        $result = ($this->price)('1', F::context('EUR'));

        expect($result->unitPrice->minor)->toBe(1250)->and($result->converted)->toBeFalse();
    });

    it('converts tiers and modifiers of the source list too', function () {
        F::price($this->retail, $this->variant, 50000, '10');
        $eur = F::list('retail-eur', 'EUR');
        $eur->update(['auto_convert' => true, 'conversion' => ['source_price_list_id' => $this->retail->id]]);

        expect(($this->price)('10', F::context('EUR'))->unitPrice->minor)->toBe(470);
    });

    it('does not convert when auto_convert is off but still falls back to the base list for other currencies', function () {
        $result = ($this->price)('1', F::context('USD'));

        expect($result->unitPrice->minor)->toBe(1020)->and($result->unitPrice->currency)->toBe('USD')->and($result->converted)->toBeTrue();
    });

    it('leaves a line unpriced instead of converting 1:1 when no rate exists', function () {
        $many = $this->resolver->priceMany([new PriceRequest('a', $this->variant->id)], F::context('AED'));

        expect($many)->toBe([]);
    });

    it('applies the cash rounding step of the currency', function () {
        F::rate('RUB', 'CHF', '0.01037000');

        $result = ($this->price)('1', F::context('CHF'));

        expect($result->unitPrice->minor)->toBe(1035); // 10.37 -> 10.35 (step 0.05)
    });
});

describe('price rules', function () {
    it('applies percent, fixed and fixed-price rules in priority order and reports them', function () {
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'])->create(['name' => 'Ten off', 'priority' => 1]);
        PriceRule::factory()->acting(['type' => 'fixed_off', 'amounts' => ['RUB' => '5000']])->create(['name' => 'Fifty off', 'priority' => 2]);

        $result = ($this->price)();

        expect($result->unitPrice->minor)->toBe(85000)
            ->and($result->originalUnitPrice->minor)->toBe(100000)
            ->and(array_map(fn ($r) => [$r->name, $r->effect->minor], $result->appliedRules))->toBe([['Ten off', -10000], ['Fifty off', -5000]]);

        PriceRule::factory()->acting(['type' => 'fixed_price', 'amounts' => ['RUB' => '77700']])->create(['priority' => 3]);
        expect(($this->price)()->unitPrice->minor)->toBe(77700);
    });

    it('stops after a stop_processing rule and respects scope, validity and activity', function () {
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '50'])->create(['name' => 'Inactive', 'priority' => 0, 'is_active' => false]);
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '50'])->create(['name' => 'Future', 'priority' => 0, 'valid_from' => now()->addDay()]);
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '50'])->create(['name' => 'Other list', 'priority' => 0, 'price_list_id' => F::list('elsewhere')->id]);
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'])->create(['name' => 'First', 'priority' => 1, 'stop_processing' => true, 'price_list_id' => $this->retail->id]);
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'])->create(['name' => 'Never', 'priority' => 2]);

        $result = ($this->price)();

        expect($result->unitPrice->minor)->toBe(90000)->and($result->appliedRules)->toHaveCount(1);
    });

    it('matches customer group, channel and minimum quantity conditions', function () {
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '20'], ['customer_group_ids' => [7], 'min_quantity' => '5'])->create();

        $unit = fn (string $qty, $ctx) => ($this->price)($qty, $ctx)->unitPrice->minor;

        expect($unit('5', F::context(groupId: 7)))->toBe(80000)
            ->and($unit('4', F::context(groupId: 7)))->toBe(100000)
            ->and($unit('5', F::context(groupId: 8)))->toBe(100000)
            ->and($unit('5', F::context()))->toBe(100000);
    });

    it('matches category (including ancestors), brand and product conditions', function () {
        $parent = Category::factory()->create();
        $child = Category::factory()->under($parent)->create();
        $brand = Brand::factory()->create();
        $product = Modules\Catalog\Domain\Models\Product::query()->findOrFail($this->variant->product_id);
        $product->categories()->attach($child->id);
        $product->forceFill(['brand_id' => $brand->id])->save();
        $otherVariant = F::variant('ELSEWHERE');
        F::price($this->retail, $otherVariant, 100000);

        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'], ['category_ids' => [$parent->id]])->create(['name' => 'By category']);
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'], ['brand_ids' => [$brand->id]])->create(['name' => 'By brand']);
        PriceRule::factory()->acting(['type' => 'fixed_off', 'amounts' => ['RUB' => '1000']], ['product_ids' => [$product->id]])->create(['name' => 'By product']);

        $matched = ($this->price)();
        $other = $this->resolver->price(new PriceRequest('o', $otherVariant->id), F::context());

        expect(array_map(fn ($r) => $r->name, $matched->appliedRules))->toBe(['By category', 'By brand', 'By product'])
            ->and($matched->unitPrice->minor)->toBe(100000 - 10000 - 9000 - 1000)
            ->and($other->appliedRules)->toBe([]);
    });

    it('applies quantity tier tables', function () {
        PriceRule::factory()->acting(['type' => 'tier_table', 'tiers' => [['min_qty' => '10', 'percent' => '5'], ['min_qty' => '50', 'percent' => '10']]])->create();

        $unit = fn (string $qty) => ($this->price)($qty)->unitPrice->minor;

        expect($unit('9'))->toBe(100000)->and($unit('10'))->toBe(95000)->and($unit('49'))->toBe(95000)->and($unit('50'))->toBe(90000);
    });

    it('converts base-currency fixed amounts of a rule to the working currency and skips rules without an amount', function () {
        $eur = F::list('retail-eur', 'EUR');
        F::price($eur, $this->variant, 2000);
        PriceRule::factory()->acting(['type' => 'fixed_off', 'amounts' => ['RUB' => '10000']])->create(['name' => 'Base amount']);   // 100 RUB = 0.94 EUR
        PriceRule::factory()->acting(['type' => 'fixed_off', 'amounts' => ['USD' => '100']])->create(['name' => 'USD only', 'priority' => 1]);

        $result = ($this->price)('1', F::context('EUR'));

        expect($result->unitPrice->minor)->toBe(2000 - 94)->and($result->appliedRules)->toHaveCount(1);
    });

    it('never produces a negative price', function () {
        PriceRule::factory()->acting(['type' => 'fixed_off', 'amounts' => ['RUB' => '99999999']])->create();

        expect(($this->price)()->unitPrice->minor)->toBe(0);
    });
});

describe('batch pricing', function () {
    it('uses a constant number of queries regardless of the number of lines', function () {
        PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'], ['customer_group_ids' => [7]])->create();
        $variants = collect(range(1, 30))->map(fn (int $i) => F::variant("BULK-{$i}"));
        $variants->each(fn ($v) => F::price($this->retail, $v, 1000 * 10) && F::price($this->retail, $v, 900 * 10, '10'));

        $count = function (int $lines) use ($variants): int {
            $requests = $variants->take($lines)->map(fn ($v) => new PriceRequest("v{$v->id}", $v->id, '10'))->all();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $results = $this->resolver->priceMany($requests, F::context(groupId: 7));
            DB::disableQueryLog();

            expect($results)->toHaveCount($lines);

            return count(DB::getQueryLog());
        };

        $count(1); // warm per-process caches (currency metadata)
        $small = $count(2);
        $large = $count(30);

        expect($large)->toBe($small)->and($large)->toBeLessThanOrEqual(12);
    });

    it('prices converted lines in bulk with one rate lookup', function () {
        $variants = collect(range(1, 15))->map(fn (int $i) => F::variant("CONV-{$i}"));
        $variants->each(fn ($v) => F::price($this->retail, $v, 12345));
        $requests = $variants->map(fn ($v) => new PriceRequest("v{$v->id}", $v->id))->all();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $results = $this->resolver->priceMany($requests, F::context('EUR'));
        $queries = count(DB::getQueryLog());

        expect($results)->toHaveCount(15)->and($queries)->toBeLessThanOrEqual(14);
    });
});

describe('invariants', function () {
    it('keeps prices non-negative with deterministic pseudo-random lists, rules, modifiers and quantities', function () {
        mt_srand(20261007);
        F::price($this->retail, $this->variant, 55555, '5');
        F::price($this->retail, $this->variant, 40000, '25');
        $eur = F::list('retail-eur', 'EUR');
        $eur->update(['auto_convert' => true, 'conversion' => ['source_price_list_id' => $this->retail->id, 'markup_percent' => '3', 'rounding' => ['strategy' => 'ending', 'ending' => 99]]]);

        $types = [['type' => 'percent_off', 'value' => '33.3'], ['type' => 'fixed_off', 'amounts' => ['RUB' => '150000', 'EUR' => '900']], ['type' => 'fixed_price', 'amounts' => ['RUB' => '1', 'EUR' => '1']], ['type' => 'percent_off', 'value' => '100']];
        foreach ($types as $i => $action) {
            PriceRule::factory()->acting($action, $i % 2 === 0 ? [] : ['min_quantity' => '10'])->create(['priority' => $i]);
        }

        for ($i = 0; $i < 60; $i++) {
            $currency = ['RUB', 'EUR', 'USD'][mt_rand(0, 2)];
            $modifiers = [];
            for ($m = mt_rand(0, 3); $m > 0; $m--) {
                $modifiers[] = mt_rand(0, 1)
                    ? new OptionPriceModifier('o', 'f', PriceModifierType::Fixed, Money::ofMinor(mt_rand(-200000, 200000), $currency))
                    : new OptionPriceModifier('o', 'p', PriceModifierType::Percent, null, (string) mt_rand(-90, 150));
            }

            $result = ($this->price)((string) mt_rand(1, 80), F::context($currency), $modifiers);

            expect($result->unitPrice->minor)->toBeGreaterThanOrEqual(0)
                ->and($result->originalUnitPrice->minor)->toBeGreaterThanOrEqual(0)
                ->and($result->unitPrice->currency)->toBe($currency)
                ->and($result->compareAtPrice === null || $result->compareAtPrice->minor > $result->unitPrice->minor)->toBeTrue();
        }
    });

    it('keeps the psychological rounding promises', function () {
        foreach (range(1, 2000, 7) as $minor) {
            $ending = Modules\Pricing\Application\Calculation\PsychologicalRounding::apply(Money::ofMinor($minor, 'EUR'), ['strategy' => 'ending', 'ending' => 99])->minor;
            $step = Modules\Pricing\Application\Calculation\PsychologicalRounding::apply(Money::ofMinor($minor, 'EUR'), ['strategy' => 'step', 'step' => 50])->minor;

            expect($ending % 100)->toBe(99)->and($ending)->toBeGreaterThanOrEqual($minor)->and($ending - $minor)->toBeLessThan(100)
                ->and($step % 50)->toBe(0)->and(abs($step - $minor))->toBeLessThanOrEqual(25);
        }

        expect(Modules\Pricing\Application\Calculation\PsychologicalRounding::apply(Money::ofMinor(0, 'EUR'), ['strategy' => 'ending', 'ending' => 99])->minor)->toBe(0);
    });
});
