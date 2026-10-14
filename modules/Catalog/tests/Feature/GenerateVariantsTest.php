<?php

use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Application\Data\VariantGenerationOptions;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\VariantPlanStatus;
use Modules\Catalog\Domain\Exceptions\CatalogRuleViolation;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Domain\ValueObjects\CombinationHash;
use Modules\Catalog\Tests\Support\OptionFixtures as F;

function tshirt(): Product
{
    return F::product([
        'color' => ['type' => OptionType::Swatch, 'values' => ['red' => ['label' => ['en' => 'Red'], 'sku_suffix' => 'RD'], 'blue' => 'Blue']],
        'size' => ['values' => ['s' => 'S', 'm' => 'M', 'l' => 'L']],
        'engraving' => ['type' => OptionType::Text, 'required' => false, 'variant' => false],
    ]);
}

it('previews the plan without writing anything', function () {
    $product = tshirt();

    $plan = GenerateVariants::make()->handle($product, new VariantGenerationOptions(dryRun: true));

    expect($plan->dryRun)->toBeTrue()
        ->and($plan->count(VariantPlanStatus::New))->toBe(6)
        ->and(ProductVariant::query()->where('product_id', $product->id)->count())->toBe(0);
});

it('creates one variant per combination with option links, hash and unique SKUs', function () {
    $product = tshirt();

    $plan = GenerateVariants::make()->handle($product, new VariantGenerationOptions(skuTemplate: '{SKU}-{color}-{size}'));

    $variants = ProductVariant::query()->where('product_id', $product->id)->with('optionValues')->orderBy('id')->get();
    expect($variants)->toHaveCount(6)
        ->and($plan->createdVariantIds)->toHaveCount(6)
        ->and($variants->pluck('sku')->all())->toBe(['TSHIRT-RD-S', 'TSHIRT-RD-M', 'TSHIRT-RD-L', 'TSHIRT-BLUE-S', 'TSHIRT-BLUE-M', 'TSHIRT-BLUE-L'])
        ->and($variants->first()->optionValues)->toHaveCount(2)
        ->and($variants->every(fn ($v) => $v->is_active && ! $v->is_default))->toBeTrue();

    $red = F::value('color', 'red');
    $s = F::value('size', 's');
    expect($variants->first()->combination_hash)->toBe(CombinationHash::of([$red->id, $s->id]));
});

it('is idempotent and only adds missing combinations', function () {
    $product = tshirt();
    GenerateVariants::make()->handle($product);

    $again = GenerateVariants::make()->handle($product);
    expect($again->createdVariantIds)->toBe([])->and($again->count(VariantPlanStatus::Exists))->toBe(6);

    // A new value appears → only its combinations are created.
    $color = $product->productOptions()->with('option')->get()->firstWhere(fn ($po) => $po->option->code === 'color')->option;
    $color->values()->create(['code' => 'green', 'label' => ['en' => 'Green']]);

    $third = GenerateVariants::make()->handle($product->refresh());
    expect($third->createdVariantIds)->toHaveCount(3)
        ->and(ProductVariant::query()->where('product_id', $product->id)->count())->toBe(9);
});

it('skips combinations excluded by rules and reports them in the preview', function () {
    $product = tshirt();
    SaveOptionRule::make()->handle($product, [
        'type' => OptionRuleType::Excludes,
        'condition' => ['option' => 'color', 'in' => ['red']],
        'target' => ['option' => 'size', 'values' => ['s']],
        'message' => ['en' => 'No red S'],
    ]);

    $preview = GenerateVariants::make()->handle($product->refresh(), new VariantGenerationOptions(dryRun: true));
    expect($preview->count(VariantPlanStatus::Excluded))->toBe(1)
        ->and($preview->count(VariantPlanStatus::New))->toBe(5);

    GenerateVariants::make()->handle($product);
    expect(ProductVariant::query()->where('product_id', $product->id)->count())->toBe(5);
});

it('reports and optionally deactivates orphaned variants', function () {
    $product = tshirt();
    GenerateVariants::make()->handle($product);

    SaveOptionRule::make()->handle($product, [
        'type' => OptionRuleType::Excludes,
        'condition' => ['option' => 'color', 'in' => ['blue']],
        'target' => ['option' => 'size', 'values' => ['l']],
    ]);

    $report = GenerateVariants::make()->handle($product->refresh(), new VariantGenerationOptions(dryRun: true));
    expect($report->orphanVariantIds)->toHaveCount(1);

    GenerateVariants::make()->handle($product, new VariantGenerationOptions(deactivateOrphans: true));
    expect(ProductVariant::query()->where('product_id', $product->id)->where('is_active', false)->count())->toBe(1);
});

it('keeps SKUs globally unique across products', function () {
    $first = tshirt();
    GenerateVariants::make()->handle($first, new VariantGenerationOptions(skuTemplate: 'FIXED'));

    expect(ProductVariant::query()->where('product_id', $first->id)->orderBy('id')->pluck('sku')->all())
        ->toBe(['FIXED', 'FIXED-2', 'FIXED-3', 'FIXED-4', 'FIXED-5', 'FIXED-6']);
});

it('only works for configurable products with variant options', function () {
    $simple = Product::factory()->create();
    expect(fn () => GenerateVariants::make()->handle($simple))->toThrow(CatalogRuleViolation::class);

    $noVariantOptions = F::product(['engraving' => ['type' => OptionType::Text]], 'ENGR');
    expect(fn () => GenerateVariants::make()->handle($noVariantOptions))->toThrow(CatalogRuleViolation::class);
});
