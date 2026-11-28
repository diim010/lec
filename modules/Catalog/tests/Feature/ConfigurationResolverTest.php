<?php

use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Application\Data\AvailabilityData;
use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Application\Data\ConfigurationPrice;
use Modules\Catalog\Application\Data\OptionPriceModifier;
use Modules\Catalog\Domain\Contracts\ConfigurationAvailability;
use Modules\Catalog\Domain\Contracts\ConfigurationPricer;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Core\Domain\Context\CommerceContext;
use Modules\Core\Domain\Money\Money;
use Modules\Inventory\Tests\Support\InventoryFixtures;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->ctx = new CommerceContext(locale: 'en', currency: 'RUB');

    $this->product = F::product([
        'color' => ['type' => OptionType::Swatch, 'values' => [
            'red' => ['label' => ['en' => 'Red'], 'weight_modifier_grams' => 10],
            'blue' => ['label' => ['en' => 'Blue'], 'price_modifier_type' => 'percent', 'price_modifier_percent' => '10'],
        ]],
        'size' => ['values' => ['m' => 'M', 'l' => ['label' => ['en' => 'L'], 'price_modifier_type' => 'fixed', 'price_modifier_amounts' => ['RUB' => '30000']]]],
        'material' => ['type' => OptionType::Radio, 'required' => false, 'variant' => false, 'values' => ['cotton' => 'Cotton', 'metal' => 'Metal']],
        'engraving' => ['type' => OptionType::Text, 'required' => false, 'variant' => false, 'config' => ['max_length' => 8]],
    ], 'POLO');
    $this->product->forceFill(['weight_grams' => 200])->save();
    GenerateVariants::make()->handle($this->product);
    SaveOptionRule::make()->handle($this->product, [
        'type' => OptionRuleType::ShowsIf,
        'condition' => ['option' => 'material', 'in' => ['metal']],
        'target' => ['option' => 'engraving'],
    ]);

    $this->resolve = fn (array $selections, string $qty = '1', ?CommerceContext $ctx = null) => app(ConfigurationResolver::class)
        ->resolve($this->product->id, new ConfigurationInput($selections, $qty), $ctx ?? $this->ctx);
});

it('resolves a valid selection to its variant, weight and modifiers', function () {
    $variant = ProductVariant::query()->where('sku', 'POLO-RED-L')->firstOrFail();
    InventoryFixtures::receive(InventoryFixtures::warehouse(['code' => 'WH-1']), $variant, '4');

    $result = ($this->resolve)(['color' => 'red', 'size' => 'l']);

    expect($result->isValid)->toBeTrue()
        ->and($result->variantId)->toBe($variant->id)
        ->and($result->sku)->toBe('POLO-RED-L')
        ->and($result->weightGrams)->toBe(210) // 200 product + 10 red
        ->and($result->options)->toHaveCount(2)
        ->and($result->priceModifiers)->toHaveCount(1)
        ->and($result->priceModifiers[0]->fixed->minor)->toBe(30000)
        ->and($result->unitPrice)->toBeNull()   // variant has no price
        // Inventory is enabled, so availability comes from the stock ledger.
        ->and($result->availability->jsonSerialize())->toBe([
            'available_quantity' => '4',
            'in_stock' => true,
            'backorderable' => false,
        ]);
});

it('returns selection errors in the result instead of throwing', function () {
    $result = ($this->resolve)(['color' => 'purple']);

    expect($result->isValid)->toBeFalse()
        ->and($result->variantId)->toBeNull()
        ->and(array_map(fn ($e) => $e->code, $result->errors))->toContain('invalid_value', 'required');

    $bad = ($this->resolve)(['color' => 'red', 'size' => 'm'], 'abc');
    expect($bad->isValid)->toBeFalse()->and($bad->errors[0]->code)->toBe('invalid_quantity');
});

it('exposes option states so the UI can follow rules', function () {
    $cotton = ($this->resolve)(['color' => 'red', 'size' => 'm', 'material' => 'cotton']);
    $metal = ($this->resolve)(['color' => 'red', 'size' => 'm', 'material' => 'metal']);

    expect($cotton->optionStates['engraving']->visible)->toBeFalse()
        ->and($metal->optionStates['engraving']->visible)->toBeTrue()
        ->and($metal->isValid)->toBeTrue();

    $submitted = ($this->resolve)(['color' => 'red', 'size' => 'm', 'material' => 'cotton', 'engraving' => 'Hi']);
    expect($submitted->isValid)->toBeFalse();
});

it('reports unavailable combinations (inactive or never generated variants)', function () {
    ProductVariant::query()->where('sku', 'POLO-BLUE-M')->update(['is_active' => false]);

    $result = ($this->resolve)(['color' => 'blue', 'size' => 'm']);

    expect($result->isValid)->toBeFalse()->and($result->errors[0]->code)->toBe('variant_unavailable');
});

it('converts fixed price modifiers into the context currency using the base amount', function () {
    $this->product->productOptions()->with('option.values')->get()->firstWhere(fn ($po) => $po->option->code === 'size')
        ->option->values->firstWhere('code', 'l')->update(['price_modifier_amounts' => ['RUB' => '100000']]);

    $usd = ($this->resolve)(['color' => 'red', 'size' => 'l'], '1', new CommerceContext(locale: 'en', currency: 'USD'));

    // 1000.00 RUB × 0.0102 = 10.20 USD
    expect($usd->isValid)->toBeTrue()
        ->and($usd->priceModifiers[0]->fixed->currency)->toBe('USD')
        ->and($usd->priceModifiers[0]->fixed->decimal())->toBe('10.20');
});

it('asks Pricing and Inventory through the optional extension contracts', function () {
    app()->bind(ConfigurationPricer::class, fn () => new class implements ConfigurationPricer
    {
        public function price(int $variantId, string $quantity, array $optionModifiers, CommerceContext $context): ConfigurationPrice
        {
            $base = Money::of('1000.00', $context->currency);
            $total = array_reduce($optionModifiers, fn (Money $carry, OptionPriceModifier $m) => $m->applyTo($carry), $base);

            return new ConfigurationPrice($total->multipliedBy($quantity), $base);
        }
    });
    app()->bind(ConfigurationAvailability::class, fn () => new class implements ConfigurationAvailability
    {
        public function availability(int $variantId, string $quantity, CommerceContext $context): AvailabilityData
        {
            return new AvailabilityData('5', bccomp($quantity, '5', 4) <= 0);
        }
    });
    app()->forgetInstance(ConfigurationResolver::class);

    $blueL = ($this->resolve)(['color' => 'blue', 'size' => 'l'], '2');

    // 1000 + 10 % (blue) = 1100, + 300 (L) = 1400, × 2
    expect($blueL->unitPrice->decimal())->toBe('2800.00')
        ->and($blueL->compareAtPrice->decimal())->toBe('1000.00')
        ->and($blueL->availability->inStock)->toBeTrue();

    expect(($this->resolve)(['color' => 'red', 'size' => 'm'], '9')->availability->inStock)->toBeFalse();
});

it('gives the same configuration hash for the same selection regardless of order', function () {
    $a = ($this->resolve)(['color' => 'red', 'size' => 'm']);
    $b = ($this->resolve)(['size' => 'm', 'color' => 'red']);
    $c = ($this->resolve)(['size' => 'l', 'color' => 'red']);

    expect($a->configurationHash)->toBe($b->configurationHash)->and($a->configurationHash)->not->toBe($c->configurationHash);
});

it('serialises to the API shape', function () {
    $json = json_decode(json_encode(($this->resolve)(['color' => 'red', 'size' => 'l'])), true);

    expect($json)->toHaveKeys(['is_valid', 'variant_id', 'sku', 'options', 'errors', 'option_states', 'unit_price', 'weight_grams', 'configuration_hash'])
        ->and($json['option_states']['color'])->toBe(['visible' => true, 'required' => true, 'allowed_values' => ['red', 'blue']]);
});
