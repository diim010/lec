<?php

use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Data\ConfigurationInput;
use Modules\Catalog\Domain\Contracts\ConfigurationPricer;
use Modules\Catalog\Domain\Contracts\ConfigurationResolver;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Infrastructure\PricingConfigurationPricer;
use Modules\Pricing\Tests\Support\PricingFixtures as P;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);

    $this->product = F::product([
        'color' => ['type' => OptionType::Swatch, 'values' => [
            'red' => 'Red',
            'blue' => ['label' => ['en' => 'Blue'], 'price_modifier_type' => 'percent', 'price_modifier_percent' => '10'],
        ]],
        'size' => ['values' => ['m' => 'M', 'l' => ['label' => ['en' => 'L'], 'price_modifier_type' => 'fixed', 'price_modifier_amounts' => ['RUB' => '30000']]]],
    ], 'POLO');
    GenerateVariants::make()->handle($this->product);

    $this->list = P::list('retail-rub');
    foreach (ProductVariant::query()->where('product_id', $this->product->id)->get() as $variant) {
        P::price($this->list, $variant, 100000);
        P::price($this->list, $variant, 90000, '10');
    }

    $this->resolve = fn (array $selections, string $qty = '1', ?string $currency = 'RUB') => app(ConfigurationResolver::class)
        ->resolve($this->product->id, new ConfigurationInput($selections, $qty), P::context($currency));
});

it('binds the pricing implementation of the Catalog extension contract', function () {
    expect(app(ConfigurationPricer::class))->toBeInstanceOf(PricingConfigurationPricer::class);
});

it('prices a configuration with option modifiers and quantity tiers', function () {
    $plain = ($this->resolve)(['color' => 'red', 'size' => 'm']);
    $large = ($this->resolve)(['color' => 'red', 'size' => 'l']);
    $blueLarge = ($this->resolve)(['color' => 'blue', 'size' => 'l']);
    $bulk = ($this->resolve)(['color' => 'blue', 'size' => 'l'], '10');

    expect($plain->unitPrice?->minor)->toBe(100000)
        ->and($large->unitPrice?->minor)->toBe(130000)                // + 300.00 fixed
        ->and($blueLarge->unitPrice?->minor)->toBe(140000)            // + 10 % of 1000.00 + 300.00
        ->and($bulk->unitPrice?->minor)->toBe(99000 + 30000)          // tier 900.00 + 10 % + 300.00
        ->and($large->variantId)->toBe(ProductVariant::query()->where('sku', 'POLO-RED-L')->value('id'))
        ->and($large->unitPrice?->currency)->toBe('RUB');
});

it('applies price rules and conversion to configured prices', function () {
    PriceRule::factory()->acting(['type' => 'percent_off', 'value' => '10'])->create();

    $rub = ($this->resolve)(['color' => 'red', 'size' => 'l']);
    $eur = ($this->resolve)(['color' => 'red', 'size' => 'm'], '1', 'EUR');

    // Catalog converts the 300.00 RUB option fee itself; Pricing converts the base and keeps the fee in EUR.
    expect($rub->unitPrice?->minor)->toBe(117000)
        ->and($eur->unitPrice?->currency)->toBe('EUR')
        ->and($eur->unitPrice?->minor)->toBe(846);                    // 1000.00 RUB -> 9.40 EUR, minus 10 %
});

it('returns the configuration without a price when nothing is priced', function () {
    $this->list->delete();

    $result = ($this->resolve)(['color' => 'red', 'size' => 'm']);

    expect($result->isValid)->toBeTrue()->and($result->unitPrice)->toBeNull();
});

it('does not price invalid configurations', function () {
    $result = ($this->resolve)(['color' => 'purple']);

    expect($result->isValid)->toBeFalse()->and($result->unitPrice)->toBeNull();
});
