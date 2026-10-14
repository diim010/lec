<?php

use Laravel\Sanctum\Sanctum;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    $this->seed(LocalizationSeeder::class);
    Sanctum::actingAs($this->superAdmin(), ['*']);
});

it('requires authentication and the right ability', function () {
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/admin/products')->assertUnauthorized();

    Sanctum::actingAs($this->superAdmin(), ['catalog.brands.view']);
    $this->getJson('/api/v1/admin/products')->assertForbidden()->assertJsonPath('code', 'forbidden');
    $this->getJson('/api/v1/admin/brands')->assertOk();
});

it('creates a simple product with brand, categories and a default variant', function () {
    $brand = Brand::factory()->create();
    $cat = Category::factory()->create();

    $response = $this->postJson('/api/v1/admin/products', [
        'type' => 'simple', 'sku' => 'MUG-1', 'name' => ['en' => 'Blue Mug', 'ru' => 'Синяя кружка'],
        'brand' => $brand->public_id, 'categories' => [$cat->public_id], 'weight_grams' => 350, 'uom' => 'pcs',
    ])->assertCreated()
        ->assertJsonPath('data.sku', 'MUG-1')
        ->assertJsonPath('data.slugs.en', 'blue-mug')
        ->assertJsonPath('data.status', 'draft');

    $product = Product::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    expect($product->defaultVariant->sku)->toBe('MUG-1')->and($product->brand_id)->toBe($brand->id);

    $this->getJson("/api/v1/admin/products/{$product->public_id}")
        ->assertOk()
        ->assertHeader('ETag', '"v0"')
        ->assertJsonPath('data.brand.id', $brand->public_id)
        ->assertJsonPath('data.categories.0.id', $cat->public_id);
});

it('validates product payloads', function () {
    $this->postJson('/api/v1/admin/products', ['sku' => 'X'])->assertUnprocessable()->assertJsonStructure(['errors' => ['type', 'name']]);

    Product::factory()->create(['sku' => 'DUP-1']);
    $this->postJson('/api/v1/admin/products', ['type' => 'simple', 'sku' => 'dup-1', 'name' => ['en' => 'x']])->assertUnprocessable();
    $this->postJson('/api/v1/admin/products', ['type' => 'simple', 'sku' => 'N1', 'name' => ['en' => 'x'], 'brand' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('brand', 'errors');
});

it('lists with filters, search and sorting', function () {
    $cat = Category::factory()->create();
    $sub = Category::factory()->under($cat)->create();
    Product::factory()->active()->create(['sku' => 'AAA-1', 'name' => ['en' => 'Zebra lamp']])->categories()->attach($sub->id, ['position' => 0, 'is_primary' => true]);
    Product::factory()->create(['sku' => 'BBB-2', 'name' => ['en' => 'Apple lamp']]);

    expect($this->getJson('/api/v1/admin/products?filter[status]=active')->json('data.*.sku'))->toBe(['AAA-1']);
    expect($this->getJson('/api/v1/admin/products?filter[search]=apple')->json('data.*.sku'))->toBe(['BBB-2']);
    expect($this->getJson('/api/v1/admin/products?filter[category]='.$cat->public_id)->json('data.*.sku'))->toBe(['AAA-1']);
    expect($this->getJson('/api/v1/admin/products?sort=name&locales=all')->json('data.*.sku'))->toBe(['BBB-2', 'AAA-1']);
    $this->getJson('/api/v1/admin/products?filter[bogus]=1')->assertStatus(400);
});

it('uses If-Match for optimistic locking', function () {
    $id = $this->postJson('/api/v1/admin/products', ['type' => 'simple', 'sku' => 'L1', 'name' => ['en' => 'Lock']])->json('data.id');

    $this->patchJson("/api/v1/admin/products/{$id}", ['weight_grams' => 10], ['If-Match' => '"v0"'])->assertOk()->assertHeader('ETag', '"v1"');
    $this->patchJson("/api/v1/admin/products/{$id}", ['weight_grams' => 20], ['If-Match' => '"v0"'])->assertStatus(412);
    $this->patchJson("/api/v1/admin/products/{$id}", ['weight_grams' => 30])->assertOk();
});

it('publishes and archives with domain validation', function () {
    $configurable = Product::factory()->configurable()->create();
    $this->postJson("/api/v1/admin/products/{$configurable->public_id}/publish")->assertUnprocessable()->assertJsonPath('code', 'product_not_publishable');

    $id = $this->postJson('/api/v1/admin/products', ['type' => 'simple', 'sku' => 'P1', 'name' => ['en' => 'P', 'ru' => 'П']])->json('data.id');
    $this->postJson("/api/v1/admin/products/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'active');
    $this->postJson("/api/v1/admin/products/{$id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
});

it('manages options, rules and variant generation end to end', function () {
    $color = Option::factory()->ofType(OptionType::Swatch)->withValues(['red' => 'Red', 'blue' => 'Blue'])->create(['code' => 'color']);
    $size = Option::factory()->withValues(['s' => 'S', 'm' => 'M'])->create(['code' => 'size']);
    $id = $this->postJson('/api/v1/admin/products', ['type' => 'configurable', 'sku' => 'TEE', 'name' => ['en' => 'Tee']])->json('data.id');

    $this->putJson("/api/v1/admin/products/{$id}/options", ['options' => [
        ['option' => 'color', 'required' => true, 'affects_variant' => true],
        ['option' => 'size', 'required' => true, 'affects_variant' => true, 'values' => [['value' => 's'], ['value' => 'm', 'price_modifier_type' => 'fixed', 'price_modifier_amounts' => ['RUB' => 5000]]]],
    ]])->assertOk()->assertJsonCount(2, 'data.options')->assertJsonPath('data.options.1.values.1.code', 'm');

    $this->postJson("/api/v1/admin/products/{$id}/rules", [
        'type' => 'excludes', 'condition' => ['option' => 'color', 'in' => ['red']], 'target' => ['option' => 'size', 'values' => ['s']], 'message' => ['en' => 'No red S'],
    ])->assertCreated()->assertJsonPath('data.type', 'excludes');
    $this->postJson("/api/v1/admin/products/{$id}/rules", ['type' => 'excludes', 'condition' => ['option' => 'ghost', 'in' => ['x']], 'target' => ['option' => 'size']])
        ->assertUnprocessable()->assertJsonPath('code', 'rule_unknown_option');

    $this->postJson("/api/v1/admin/products/{$id}/variants/generate?dry_run=true")
        ->assertOk()
        ->assertJsonPath('data.summary', ['new' => 3, 'exists' => 0, 'excluded' => 1, 'orphans' => 0]);
    expect(ProductVariant::query()->count())->toBe(0);

    $this->postJson("/api/v1/admin/products/{$id}/variants/generate", ['sku_template' => '{SKU}-{color}-{size}'])
        ->assertCreated()
        ->assertJsonPath('data.summary.new', 3);

    $this->getJson("/api/v1/admin/products/{$id}/variants")->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.name', 'Red · M');
    $this->postJson("/api/v1/admin/products/{$id}/variants/generate")->assertCreated()->assertJsonPath('data.summary', ['new' => 0, 'exists' => 3, 'excluded' => 1, 'orphans' => 0]);
});

it('updates variants one by one and in bulk, and protects default variants', function () {
    $simple = Product::factory()->configure()->create();
    $default = $simple->defaultVariant()->first();

    $this->deleteJson("/api/v1/admin/variants/{$default->public_id}")->assertStatus(409)->assertJsonPath('code', 'default_variant_undeletable');

    $configurable = F::product(['size' => ['values' => ['s' => 'S', 'm' => 'M']]]);
    $this->postJson("/api/v1/admin/products/{$configurable->public_id}/variants/generate")->assertCreated();
    [$a, $b] = $configurable->variants()->get()->all();

    $this->patchJson("/api/v1/admin/variants/{$a->public_id}", ['barcode' => '4600000000001', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->patchJson('/api/v1/admin/variants/bulk', ['variants' => [['id' => $a->public_id, 'weight_grams' => 100], ['id' => $b->public_id, 'sku' => 'NEW-SKU']]])->assertOk()->assertJsonPath('data.updated', 2);
    expect($b->fresh()->sku)->toBe('NEW-SKU');

    $this->patchJson('/api/v1/admin/variants/bulk', ['variants' => [['id' => $a->public_id, 'sku' => 'NEW-SKU']]])->assertStatus(409)->assertJsonPath('code', 'sku_taken');
    expect($a->fresh()->weight_grams)->toBe(100); // the failed bulk did not partially apply anything new
});

it('manages categories as a tree and moves subtrees', function () {
    $a = $this->postJson('/api/v1/admin/categories', ['name' => ['en' => 'Clothing']])->assertCreated()->json('data.id');
    $b = $this->postJson('/api/v1/admin/categories', ['name' => ['en' => 'Men'], 'parent' => $a])->assertCreated()->assertJsonPath('data.depth', 1)->json('data.id');
    $c = $this->postJson('/api/v1/admin/categories', ['name' => ['en' => 'Shoes']])->json('data.id');

    $this->postJson("/api/v1/admin/categories/{$b}/move", ['parent' => $c])->assertOk()->assertJsonPath('data.depth', 1);
    expect($this->getJson("/api/v1/admin/categories?filter[parent]={$c}")->json('data.*.id'))->toBe([$b]);
    $this->postJson("/api/v1/admin/categories/{$c}/move", ['parent' => $b])->assertUnprocessable()->assertJsonPath('code', 'category_cycle');
});

it('manages option library entries and their values', function () {
    $id = $this->postJson('/api/v1/admin/options', ['code' => 'finish', 'type' => 'select', 'name' => ['en' => 'Finish']])->assertCreated()->json('data.id');

    $valueId = $this->postJson("/api/v1/admin/options/{$id}/values", [
        'code' => 'matte', 'label' => ['en' => 'Matte'], 'price_modifier_type' => 'fixed', 'price_modifier_amounts' => ['RUB' => 20000], 'sku_suffix' => 'MT',
    ])->assertCreated()->assertJsonPath('data.price_modifier.amounts.RUB', 20000)->json('data.id');
    $this->postJson("/api/v1/admin/options/{$id}/values", ['code' => 'matte', 'label' => ['en' => 'Dup']])->assertUnprocessable();

    $this->getJson("/api/v1/admin/options/{$id}?include=values")->assertOk()->assertJsonCount(1, 'data.values');
    $this->patchJson("/api/v1/admin/options/{$id}/values/{$valueId}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

    // in use → cannot be deleted
    $product = F::product(['size' => ['values' => ['s' => 'S']]]);
    $used = Option::query()->where('code', 'size')->firstOrFail();
    $this->deleteJson("/api/v1/admin/options/{$used->public_id}")->assertStatus(409)->assertJsonPath('code', 'option_in_use');
    $this->deleteJson("/api/v1/admin/options/{$id}")->assertNoContent();
});
