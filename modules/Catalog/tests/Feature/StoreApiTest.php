<?php

use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->headers = ['Accept-Language' => 'en'];
});

it('exposes only active, visible, published products', function () {
    Product::factory()->active()->create(['sku' => 'LIVE-1']);
    Product::factory()->create(['sku' => 'DRAFT-1']);
    Product::factory()->active()->create(['sku' => 'HIDDEN-1', 'is_visible' => false]);
    Product::factory()->active()->create(['sku' => 'FUTURE-1', 'published_at' => now()->addDay()]);
    Product::factory()->state(['status' => 'archived'])->create(['sku' => 'OLD-1']);

    $this->getJson('/api/v1/store/products', $this->headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'LIVE-1')
        ->assertJsonMissingPath('data.0.status')->assertHeader('X-Channel', 'ru-store');

    $this->getJson('/api/v1/store/products/DRAFT-1', $this->headers)->assertNotFound()->assertJsonPath('code', 'not_found');
});

it('filters by category subtree, brand, search and filterable attributes and sorts by name', function () {
    $root = Category::factory()->create();
    $leaf = Category::factory()->under($root)->create();
    $brand = Brand::factory()->create();
    Attribute::create(['code' => 'color', 'name' => ['en' => 'Colour'], 'type' => 'text', 'is_filterable' => true]);
    Attribute::create(['code' => 'secret', 'name' => ['en' => 'Secret'], 'type' => 'text', 'is_filterable' => false]);

    $a = Product::factory()->active()->create(['sku' => 'A-1', 'name' => ['en' => 'Zeta chair'], 'brand_id' => $brand->id, 'attributes' => ['color' => 'red', 'secret' => 'x']]);
    $a->categories()->attach($leaf->id, ['position' => 0, 'is_primary' => true]);
    Product::factory()->active()->create(['sku' => 'B-2', 'name' => ['en' => 'Alpha table'], 'attributes' => ['color' => 'blue', 'secret' => 'x']]);

    expect($this->getJson('/api/v1/store/products?filter[category]='.$root->public_id, $this->headers)->json('data.*.sku'))->toBe(['A-1'])
        ->and($this->getJson('/api/v1/store/products?filter[brand]='.$brand->code, $this->headers)->json('data.*.sku'))->toBe(['A-1'])
        ->and($this->getJson('/api/v1/store/products?filter[search]=table', $this->headers)->json('data.*.sku'))->toBe(['B-2'])
        ->and($this->getJson('/api/v1/store/products?filter[attributes][color]=red', $this->headers)->json('data.*.sku'))->toBe(['A-1'])
        ->and($this->getJson('/api/v1/store/products?filter[attributes][secret]=x', $this->headers)->json('data'))->toHaveCount(2) // non-filterable attributes are ignored
        ->and($this->getJson('/api/v1/store/products?sort=name', $this->headers)->json('data.*.sku'))->toBe(['B-2', 'A-1']);
});

it('shows a product by id, slug or sku with options and rules', function () {
    $product = F::product(['color' => ['type' => OptionType::Swatch, 'values' => ['red' => 'Red', 'blue' => 'Blue']], 'engraving' => ['type' => OptionType::Text, 'required' => false, 'variant' => false]], 'TEE');
    $product->update(['status' => 'active', 'published_at' => now()->subDay(), 'slug' => ['en' => 'classic-tee']]);
    GenerateVariants::make()->handle($product);
    SaveOptionRule::make()->handle($product, ['type' => OptionRuleType::ShowsIf, 'condition' => ['option' => 'color', 'in' => ['red']], 'target' => ['option' => 'engraving']]);

    foreach ([$product->public_id, 'classic-tee', 'TEE'] as $key) {
        $this->getJson("/api/v1/store/products/{$key}?include=variants", $this->headers)
            ->assertOk()
            ->assertJsonPath('data.sku', 'TEE')
            ->assertJsonCount(2, 'data.options')
            ->assertJsonPath('data.options.0.values.1.code', 'blue')
            ->assertJsonPath('data.options.1.values', null)
            ->assertJsonPath('data.rules.0.type', 'shows_if')
            ->assertJsonCount(2, 'data.variants');
    }
});

it('configures a product: valid, invalid and rule-driven states', function () {
    $product = F::product(['color' => ['type' => OptionType::Swatch, 'values' => ['red' => 'Red', 'blue' => 'Blue']], 'engraving' => ['type' => OptionType::Text, 'required' => false, 'variant' => false]], 'TEE');
    $product->update(['status' => 'active', 'published_at' => now()->subDay()]);
    GenerateVariants::make()->handle($product);
    SaveOptionRule::make()->handle($product, ['type' => OptionRuleType::ShowsIf, 'condition' => ['option' => 'color', 'in' => ['red']], 'target' => ['option' => 'engraving']]);

    $ok = $this->postJson("/api/v1/store/products/{$product->public_id}/configure", ['selections' => ['color' => 'red', 'engraving' => 'Hi']], $this->headers)->assertOk();
    expect($ok->json('data.is_valid'))->toBeTrue()->and($ok->json('data.sku'))->toBe('TEE-RED')->and($ok->json('data.option_states.engraving.visible'))->toBeTrue();

    $blue = $this->postJson("/api/v1/store/products/{$product->public_id}/configure", ['selections' => ['color' => 'blue', 'engraving' => 'Hi']], $this->headers)->assertOk();
    expect($blue->json('data.is_valid'))->toBeFalse()
        ->and($blue->json('data.option_states.engraving.visible'))->toBeFalse()
        ->and($blue->json('data.errors.0.code'))->toBe('not_available');

    $this->postJson("/api/v1/store/products/{$product->public_id}/configure", ['quantity' => 0], $this->headers)->assertUnprocessable();
});

it('lists the category tree and brands', function () {
    $clothes = Category::factory()->create(['name' => ['en' => 'Clothes']]);
    $men = Category::factory()->under($clothes)->create(['name' => ['en' => 'Men']]);
    Category::factory()->under($men)->create(['name' => ['en' => 'Jackets']]);
    Category::factory()->create(['name' => ['en' => 'Hidden'], 'is_active' => false]);
    Brand::factory()->create();

    $tree = $this->getJson('/api/v1/store/categories', $this->headers)->assertOk();
    expect($tree->json('data'))->toHaveCount(1)
        ->and($tree->json('data.0.children.0.children.0.name'))->toBe('Jackets');

    expect($this->getJson('/api/v1/store/categories?depth=1', $this->headers)->json('data.0.children'))->toBe([]);
    $this->getJson("/api/v1/store/categories/{$men->public_id}", $this->headers)->assertOk()->assertJsonPath('data.name', 'Men');
    $this->getJson('/api/v1/store/brands', $this->headers)->assertOk()->assertJsonCount(1, 'data');
});
