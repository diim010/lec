<?php

use Modules\Catalog\Application\Actions\ChangeProductStatus;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Application\Actions\SaveProduct;
use Modules\Catalog\Application\Actions\SyncProductOptions;
use Modules\Catalog\Domain\Contracts\ProductCatalog;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;

it('creates a simple product with its default variant, slugs and categories', function () {
    $cat = Category::factory()->create();
    $sub = Category::factory()->under($cat)->create();

    $product = SaveProduct::make()->handle(null, [
        'type' => ProductType::Simple, 'sku' => 'MUG-1', 'name' => ['en' => 'Blue Mug', 'ru' => 'Синяя кружка'],
    ], [$sub->id, $cat->id]);

    $variant = $product->defaultVariant;
    expect($variant)->not->toBeNull()
        ->and($variant->sku)->toBe('MUG-1')
        ->and($variant->is_default)->toBeTrue()
        ->and($product->getTranslation('slug', 'en'))->toBe('blue-mug')
        ->and($product->categories->pluck('id')->all())->toEqualCanonicalizing([$sub->id, $cat->id])
        ->and($product->categories->firstWhere('id', $sub->id)->pivot->is_primary)->toBeTrue();

    // slug uniqueness and SKU sync on update
    $other = SaveProduct::make()->handle(null, ['sku' => 'MUG-2', 'name' => ['en' => 'Blue Mug']]);
    expect($other->getTranslation('slug', 'en'))->toBe('blue-mug-2');

    SaveProduct::make()->handle($product, ['sku' => 'MUG-1B']);
    expect($product->defaultVariant()->first()->sku)->toBe('MUG-1B');
});

it('does not allow changing the product type', function () {
    $product = SaveProduct::make()->handle(null, ['sku' => 'P1', 'name' => ['en' => 'P']]);

    SaveProduct::make()->handle($product, ['type' => ProductType::Configurable]);
})->throws(DomainRuleViolation::class);

it('publishes only products that can be sold', function () {
    $configurable = Product::factory()->configurable()->create();
    expect(fn () => ChangeProductStatus::make()->handle($configurable, ProductStatus::Active))->toThrow(DomainRuleViolation::class);

    $simple = SaveProduct::make()->handle(null, ['sku' => 'S1', 'name' => ['en' => 'S', 'ru' => 'С']]);
    $published = ChangeProductStatus::make()->handle($simple, ProductStatus::Active);
    expect($published->status)->toBe(ProductStatus::Active)->and($published->published_at)->not->toBeNull();

    $nameless = Product::factory()->create(['name' => ['de' => 'Nur Deutsch']]);
    expect(fn () => ChangeProductStatus::make()->handle($nameless, ProductStatus::Active))->toThrow(DomainRuleViolation::class);
});

it('syncs product options with a value subset and price overrides', function () {
    $product = Product::factory()->configurable()->create();
    $color = Option::factory()->ofType(OptionType::Swatch)->withValues(['red' => 'Red', 'blue' => 'Blue', 'green' => 'Green'])->create(['code' => 'color']);
    $values = $color->values->keyBy('code');

    SyncProductOptions::make()->handle($product, [[
        'option_id' => $color->id, 'is_required' => true, 'affects_variant' => true,
        'values' => [
            ['option_value_id' => $values['red']->id, 'is_default' => true],
            ['option_value_id' => $values['blue']->id, 'price_modifier_type' => 'fixed', 'price_modifier_amounts' => ['RUB' => '5000']],
        ],
    ]]);

    $po = $product->productOptions()->with('allowedValues')->sole();
    expect($po->allowedValues)->toHaveCount(2)->and($po->affects_variant)->toBeTrue();

    GenerateVariants::make()->handle($product->refresh());
    expect($product->variants()->count())->toBe(2); // green is not allowed on this product

    // replacing the set removes dropped options
    SyncProductOptions::make()->handle($product, []);
    expect($product->productOptions()->count())->toBe(0);
});

it('rejects values of another option and options on simple products', function () {
    $product = Product::factory()->configurable()->create();
    $color = Option::factory()->withValues(['red' => 'Red'])->create(['code' => 'color']);
    $size = Option::factory()->withValues(['m' => 'M'])->create(['code' => 'size']);

    expect(fn () => SyncProductOptions::make()->handle($product, [['option_id' => $color->id, 'values' => [['option_value_id' => $size->values->first()->id]]]]))
        ->toThrow(DomainRuleViolation::class);

    expect(fn () => SyncProductOptions::make()->handle(Product::factory()->create(), []))->toThrow(DomainRuleViolation::class);
});

it('validates rules against the product options', function () {
    $product = F::product(['color' => ['values' => ['red' => 'Red']], 'size' => ['values' => ['m' => 'M']]]);
    $save = fn (array $data) => SaveOptionRule::make()->handle($product, ['type' => OptionRuleType::Excludes, 'message' => ['en' => 'x'], ...$data]);

    expect($save(['condition' => ['option' => 'color', 'in' => ['red']], 'target' => ['option' => 'size', 'values' => ['m']]])->exists)->toBeTrue()
        ->and(fn () => $save(['condition' => ['option' => 'ghost', 'in' => ['red']], 'target' => ['option' => 'size']]))->toThrow(DomainRuleViolation::class)
        ->and(fn () => $save(['condition' => ['option' => 'color', 'in' => ['red']], 'target' => ['option' => 'size', 'values' => ['xxl']]]))->toThrow(DomainRuleViolation::class)
        ->and(fn () => $save(['condition' => ['option' => 'color'], 'target' => ['option' => 'size']]))->toThrow(DomainRuleViolation::class);
});

it('exposes variants to other modules through the ProductCatalog contract', function () {
    $cat = Category::factory()->create();
    $sub = Category::factory()->under($cat)->create();
    $product = SaveProduct::make()->handle(null, ['sku' => 'LAMP', 'name' => ['en' => 'Lamp', 'ru' => 'Лампа'], 'tax_class_id' => 7, 'weight_grams' => 900], [$sub->id]);
    ChangeProductStatus::make()->handle($product, ProductStatus::Active);
    $variant = $product->defaultVariant;

    $catalog = app(ProductCatalog::class);
    $data = $catalog->findVariant($variant->id);

    expect($data->sku)->toBe('LAMP')
        ->and($data->isSellable)->toBeTrue()
        ->and($data->taxClassId)->toBe(7)
        ->and($data->weightGrams)->toBe(900)
        ->and($data->name)->toBe(['en' => 'Lamp', 'ru' => 'Лампа'])
        ->and($catalog->findVariantBySku('lamp')->id)->toBe($variant->id)
        ->and($catalog->findVariants([$variant->id, 99999]))->toHaveCount(1)
        ->and($catalog->findProduct($product->id)->categoryIds)->toBe([$sub->id])
        ->and($catalog->categoryIdsWithAncestors($product->id))->toEqualCanonicalizing([$cat->id, $sub->id])
        ->and($catalog->descendantCategoryIds($cat->id))->toEqualCanonicalizing([$cat->id, $sub->id]);

    ProductVariant::query()->whereKey($variant->id)->update(['is_active' => false]);
    expect($catalog->findVariant($variant->id)->isSellable)->toBeFalse();
});
