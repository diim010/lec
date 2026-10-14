<?php

/**
 * Regression tests for the Phase-3 gate findings F1–F4, F7, F12, F13 (docs/qa/phase-3-gate.md).
 */

use Filament\Facades\Filament;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Resources\Products\Pages\ListProducts;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    $this->headers = ['Accept-Language' => 'en'];
});

it('F1: bulk status actions respect per-record permissions and handle enum state', function () {
    Filament::setCurrentPanel('admin');
    $product = Product::factory()->active()->configure()->create();

    $viewer = $this->userWithPermissions(['catalog.products.view']);
    $this->actingAs($viewer);
    Livewire::test(ListProducts::class)->callTableBulkAction('archive', [$product]);
    expect($product->fresh()->status)->toBe(ProductStatus::Active);

    $editor = $this->userWithPermissions(['catalog.products.view', 'catalog.products.update']);
    $this->actingAs($editor);
    Livewire::test(ListProducts::class)->callTableBulkAction('changeStatus', [$product], ['status' => ProductStatus::Draft]);
    expect($product->fresh()->status)->toBe(ProductStatus::Draft);

    // publishing needs the publish permission
    Livewire::test(ListProducts::class)->callTableBulkAction('changeStatus', [$product], ['status' => ProductStatus::Active]);
    expect($product->fresh()->status)->toBe(ProductStatus::Draft);
});

it('F2: the store API exposes only attributes flagged for the storefront', function () {
    Attribute::create(['code' => 'material', 'name' => ['en' => 'Material'], 'type' => 'text', 'is_visible_on_storefront' => true]);
    Attribute::create(['code' => 'cost_price', 'name' => ['en' => 'Cost'], 'type' => 'text']);
    $product = Product::factory()->active()->create(['attributes' => ['material' => 'steel', 'cost_price' => '12.50', 'supplier' => 'ACME']]);

    $list = $this->getJson('/api/v1/store/products', $this->headers)->assertOk();
    expect($list->json('data.0.attributes'))->toBe(['material' => 'steel']);
    expect($this->getJson("/api/v1/store/products/{$product->public_id}", $this->headers)->json('data.attributes'))->toBe(['material' => 'steel']);

    Sanctum::actingAs($this->superAdmin(), ['*']);
    expect($this->getJson("/api/v1/admin/products/{$product->public_id}")->json('data.attributes'))->toHaveKeys(['material', 'cost_price', 'supplier']);
});

it('F3: store includes never expose inactive variants or categories', function () {
    $product = F::product(['size' => ['values' => ['s' => 'S', 'm' => 'M']]], 'LEAK');
    $product->update(['status' => 'active', 'published_at' => now()->subDay()]);
    GenerateVariants::make()->handle($product);
    ProductVariant::query()->where('sku', 'LEAK-M')->update(['is_active' => false]);
    $visible = Category::factory()->create(['name' => ['en' => 'Visible']]);
    $hidden = Category::factory()->create(['name' => ['en' => 'SECRET-INACTIVE-CAT'], 'is_active' => false]);
    $product->categories()->attach([$visible->id => ['position' => 0, 'is_primary' => true], $hidden->id => ['position' => 1, 'is_primary' => false]]);

    $index = $this->getJson('/api/v1/store/products?include=variants,categories', $this->headers)->assertOk();
    expect($index->json('data.0.variants.*.sku'))->toBe(['LEAK-S'])
        ->and($index->getContent())->not->toContain('SECRET-INACTIVE-CAT');

    $show = $this->getJson("/api/v1/store/products/{$product->public_id}?include=variants", $this->headers)->assertOk();
    expect($show->json('data.variants.*.sku'))->toBe(['LEAK-S'])->and($show->getContent())->not->toContain('SECRET-INACTIVE-CAT');

    $parent = Category::factory()->create();
    Category::factory()->under($parent)->create(['name' => ['en' => 'SECRET-CHILD'], 'is_active' => false]);
    expect($this->getJson("/api/v1/store/categories/{$parent->public_id}", $this->headers)->getContent())->not->toContain('SECRET-CHILD');
});

it('F4: hostile anonymous input yields 4xx, never 500', function () {
    $product = F::product(['qty' => ['type' => OptionType::Number, 'config' => ['min' => 1, 'max' => 10]], 'color' => ['values' => ['red' => 'Red']]], 'DOS');
    $product->update(['status' => 'active', 'published_at' => now()->subDay()]);
    GenerateVariants::make()->handle($product);
    $url = "/api/v1/store/products/{$product->public_id}/configure";

    foreach ([
        ['selections' => ['qty' => '1e5', 'color' => 'red']],
        ['selections' => ['color' => [['x']]]],
        ['selections' => ['color' => ['a' => ['b' => 'c']]]],
        ['selections' => ['qty' => 5, 'color' => 'red'], 'quantity' => '1e-9'],
        ['selections' => ['color' => str_repeat('x', 600)]],
        ['selections' => array_fill_keys(range(1, 60), 'x')],
    ] as $payload) {
        expect($this->postJson($url, $payload, $this->headers)->status())->toBeLessThan(500);
    }

    // a legitimate numeric JSON value still works
    expect($this->postJson($url, ['selections' => ['qty' => 5, 'color' => 'red']], $this->headers)->assertOk()->json('data.is_valid'))->toBeTrue();

    foreach (['filter[attributes][color][][]=x', 'filter[attributes][color][a][b]=x'] as $query) {
        expect($this->getJson("/api/v1/store/products?{$query}", $this->headers)->status())->toBeLessThan(500);
    }
});

it('F7/F12/F13: generate permission, visibility needs publish, slugs unique, used values undeletable', function () {
    $product = F::product(['size' => ['values' => ['s' => 'S']]], 'PERM');

    Sanctum::actingAs($this->userWithPermissions(['catalog.products.view', 'catalog.products.update', 'catalog.variants.create']), ['*']);
    $this->postJson("/api/v1/admin/products/{$product->public_id}/variants/generate")->assertForbidden();

    Sanctum::actingAs($this->userWithPermissions(['catalog.products.view', 'catalog.products.update']), ['*']);
    $this->patchJson("/api/v1/admin/products/{$product->public_id}", ['is_visible' => false])->assertForbidden();

    Sanctum::actingAs($this->superAdmin(), ['*']);
    $this->postJson("/api/v1/admin/products/{$product->public_id}/variants/generate")->assertCreated();

    $a = Product::factory()->create(['slug' => ['en' => 'same-slug']]);
    $this->postJson('/api/v1/admin/products', ['type' => 'simple', 'sku' => 'S-NEW', 'name' => ['en' => 'x'], 'slug' => ['en' => 'same-slug']])->assertUnprocessable();
    $this->patchJson("/api/v1/admin/products/{$a->public_id}", ['slug' => ['en' => 'same-slug']])->assertOk();

    $option = $product->productOptions()->with('option.values')->first()->option;
    $this->deleteJson("/api/v1/admin/options/{$option->public_id}/values/{$option->values->first()->public_id}")
        ->assertStatus(409)->assertJsonPath('code', 'option_value_in_use');
});
