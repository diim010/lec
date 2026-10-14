<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeSet;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Resources\Products\Pages\CreateProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\ListProducts;
use Modules\Catalog\Filament\Resources\Products\ProductResource;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('creates a simple product with its default variant and opens it for editing', function () {
    $brand = Brand::factory()->create();
    $category = Category::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'type' => 'simple',
            'name' => ['ru' => 'Кружка', 'en' => 'Mug'],
            'sku' => 'MUG-1',
            'brand_id' => $brand->id,
            'category_ids' => [$category->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $product = Product::query()->where('sku', 'MUG-1')->sole();
    expect($product->getTranslation('name', 'en'))->toBe('Mug')
        ->and($product->getTranslation('slug', 'ru'))->toBe('kruzka')
        ->and($product->brand_id)->toBe($brand->id)
        ->and($product->categories->pluck('id')->all())->toBe([$category->id])
        ->and($product->status)->toBe(ProductStatus::Draft)
        ->and($product->defaultVariant)->not->toBeNull()
        ->and($product->defaultVariant->sku)->toBe('MUG-1');
});

it('rejects a duplicate SKU regardless of case and a missing default-locale name', function () {
    Product::factory()->configure()->create(['sku' => 'TAKEN-1']);

    Livewire::test(CreateProduct::class)
        ->fillForm(['type' => 'simple', 'name' => ['ru' => 'Дубль'], 'sku' => 'taken-1'])
        ->call('create')
        ->assertHasFormErrors(['sku']);

    Livewire::test(CreateProduct::class)
        ->fillForm(['type' => 'simple', 'name' => ['ru' => '', 'en' => 'No default'], 'sku' => 'NEW-1'])
        ->call('create')
        ->assertHasFormErrors(['name.ru' => 'required']);
});

it('edits a product through the SaveProduct action: translations, categories and blank translations dropped', function () {
    $product = Product::factory()->configure()->create(['sku' => 'EDIT-1']);
    $first = Category::factory()->create();
    $second = Category::factory()->create();

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->assertFormSet(['sku' => 'EDIT-1'])
        ->fillForm([
            'name' => ['ru' => 'Новое имя', 'en' => ''],
            'category_ids' => [$second->id, $first->id],
            'weight_grams' => 350,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $product->refresh();
    expect($product->getTranslations('name'))->toBe(['ru' => 'Новое имя'])
        ->and($product->weight_grams)->toBe(350)
        ->and($product->categories()->orderByPivot('position')->pluck('catalog_categories.id')->all())->toBe([$second->id, $first->id])
        ->and($product->categories()->wherePivot('is_primary', true)->value('catalog_categories.id'))->toBe($second->id)
        ->and($product->lock_version)->toBe(1);
});

it('saves options and rules of a configurable product through the domain actions', function () {
    $product = Product::factory()->configurable()->create(['sku' => 'CFG-1']);
    $color = Option::factory()->ofType(OptionType::Swatch)->withValues(['red' => 'Red', 'blue' => 'Blue'])->create(['code' => 'color']);
    $size = Option::factory()->withValues(['s' => 'S', 'm' => 'M'])->create(['code' => 'size']);
    $engraving = Option::factory()->ofType(OptionType::Text, ['max_length' => 10])->create(['code' => 'engraving']);

    $redId = $color->values->firstWhere('code', 'red')->id;
    $blueId = $color->values->firstWhere('code', 'blue')->id;

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->set('data.product_options', [
            ['option_id' => $color->id, 'is_required' => true, 'affects_variant' => true, 'allowed_values' => [$redId, $blueId], 'default_value' => null, 'value_prices' => [
                ['option_value_id' => $blueId, 'type' => 'fixed', 'amount' => '5.50', 'percent' => null],
            ]],
            ['option_id' => $size->id, 'is_required' => true, 'affects_variant' => true, 'allowed_values' => $size->values->pluck('id')->all(), 'default_value' => null, 'value_prices' => []],
            ['option_id' => $engraving->id, 'is_required' => false, 'affects_variant' => false, 'allowed_values' => [], 'default_value' => null, 'value_prices' => []],
        ])
        ->set('data.option_rules', [
            'a' => ['type' => 'excludes', 'data' => ['match' => 'all', 'conditions' => [['option' => 'color', 'operator' => 'in', 'values' => ['red'], 'value' => null]], 'target_option' => 'size', 'target_values' => ['m'], 'message' => ['ru' => 'Нет', 'en' => ''], 'is_active' => true]],
            'b' => ['type' => 'shows_if', 'data' => ['match' => 'any', 'conditions' => [
                ['option' => 'color', 'operator' => 'in', 'values' => ['blue'], 'value' => null],
                ['option' => 'size', 'operator' => 'in', 'values' => ['s'], 'value' => null],
            ], 'target_option' => 'engraving', 'target_values' => [], 'is_active' => true]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $product->refresh();
    expect($product->productOptions()->with('option')->get()->map(fn ($po) => $po->option->code)->all())->toBe(['color', 'size', 'engraving']);

    $colorOption = $product->productOptions()->with('allowedValues')->get()->firstWhere('option_id', $color->id);
    $blueRow = $colorOption->allowedValues->firstWhere('option_value_id', $blueId);
    expect($colorOption->allowedValues)->toHaveCount(2)
        ->and($blueRow->price_modifier_type->value)->toBe('fixed')
        ->and($blueRow->price_modifier_amounts)->toBe(['RUB' => '550'])
        ->and($product->productOptions()->get()->firstWhere('option_id', $engraving->id)->affects_variant)->toBeFalse();

    $rules = $product->optionRules()->get();
    expect($rules)->toHaveCount(2)
        ->and($rules[0]->type)->toBe(OptionRuleType::Excludes)
        ->and($rules[0]->condition)->toEqual(['option' => 'color', 'in' => ['red']])
        ->and($rules[0]->target)->toEqual(['option' => 'size', 'values' => ['m']])
        ->and($rules[0]->getTranslations('message'))->toBe(['ru' => 'Нет'])
        ->and($rules[1]->condition)->toEqual(['any' => [['option' => 'color', 'in' => ['blue']], ['option' => 'size', 'in' => ['s']]]]);

    // Reloading shows what was saved; saving again keeps the same two rules.
    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->assertCount('data.option_rules', 2)
        ->call('save')
        ->assertHasNoFormErrors();
    expect($product->optionRules()->count())->toBe(2);
});

it('keeps rules the builder cannot express untouched', function () {
    $product = F::product(['color' => ['values' => ['red' => 'Red', 'blue' => 'Blue']], 'size' => ['values' => ['s' => 'S']]]);
    $nested = $product->optionRules()->create([
        'type' => OptionRuleType::Excludes,
        'condition' => ['not' => ['option' => 'color', 'in' => ['red']]],
        'target' => ['option' => 'size', 'values' => ['s']],
    ]);

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->assertCount('data.option_rules', 0)
        ->assertFormSet(['hidden_rules' => 1])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($nested->fresh())->not->toBeNull();
});

it('publishes and archives through ChangeProductStatus and explains why a product cannot be published', function () {
    $product = F::product(['color' => ['values' => ['red' => 'Red']]], 'PUB-1');

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->callAction('publish')
        ->assertNotified();
    expect($product->fresh()->status)->toBe(ProductStatus::Draft);

    ProductVariant::factory()->for($product)->create(['sku' => 'PUB-1-RED', 'combination_hash' => str_repeat('a', 64)]);

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->callAction('publish')
        ->assertFormSet(['status' => ProductStatus::Active]);
    expect($product->fresh()->status)->toBe(ProductStatus::Active)->and($product->fresh()->published_at)->not->toBeNull();

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->assertActionHidden('publish')
        ->callAction('archive')
        ->assertFormSet(['status' => ProductStatus::Archived]);
    expect($product->fresh()->status)->toBe(ProductStatus::Archived);
});

it('rolls the whole save back when the requested status is not allowed', function () {
    $product = F::product(['color' => ['values' => ['red' => 'Red']]], 'ROLL-1');

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->fillForm(['status' => 'active', 'weight_grams' => 999])
        ->call('save');

    expect($product->fresh()->weight_grams)->not->toBe(999)->and($product->fresh()->status)->toBe(ProductStatus::Draft);
});

it('filters the list by status tab, search and type and changes status in bulk', function () {
    $active = Product::factory()->configure()->active()->create(['sku' => 'ACT-1', 'name' => ['ru' => 'Зелёный чай', 'en' => 'Green tea']]);
    $draft = Product::factory()->configure()->create(['sku' => 'DRF-1', 'name' => ['ru' => 'Чёрный чай', 'en' => 'Black tea']]);
    $configurable = F::product(['color' => ['values' => ['red' => 'Red']]], 'CFG-LIST');

    Livewire::test(ListProducts::class)->set('activeTab', 'active')->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$draft]);
    Livewire::test(ListProducts::class)->searchTable('DRF-1')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$active]);
    Livewire::test(ListProducts::class)->searchTable('елёный')->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$draft]);
    session()->flush(); // search and filters persist in the session
    Livewire::test(ListProducts::class)->filterTable('type', ['configurable'])->call('applyTableFilters')->assertCanSeeTableRecords([$configurable])->assertCanNotSeeTableRecords([$active, $draft]);

    session()->flush();
    Livewire::test(ListProducts::class)
        ->callTableBulkAction('archive', [$active, $draft]);
    expect($active->fresh()->status)->toBe(ProductStatus::Archived)->and($draft->fresh()->status)->toBe(ProductStatus::Archived);
});

it('finds products in global search by product SKU, variant SKU and name', function () {
    $product = F::product(['color' => ['values' => ['red' => 'Red']]], 'SEARCH-1');
    ProductVariant::factory()->for($product)->create(['sku' => 'VAR-ONLY-77', 'combination_hash' => str_repeat('b', 64)]);

    foreach (['search-1', 'VAR-ONLY-77'] as $term) {
        expect(ProductResource::getGlobalSearchResults($term))->toHaveCount(1);
    }
    expect(ProductResource::getGlobalSearchResults($product->getTranslation('name', 'en')))->toHaveCount(1);
});

it('forbids the product screens without catalog.products.view', function () {
    $this->actingAs($this->userWithPermissions(['catalog.brands.view']));
    $product = Product::factory()->configure()->create();

    Livewire::test(ListProducts::class)->assertForbidden();
    $this->get(ProductResource::getUrl('index'))->assertForbidden();
    $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertForbidden();

    $this->actingAs($this->userWithPermissions(['catalog.products.view']));
    $this->get(ProductResource::getUrl('index'))->assertOk();
    $this->get(ProductResource::getUrl('create'))->assertForbidden();
});

it('renders dynamic characteristic fields from the attribute set and saves SEO data', function () {
    $country = Attribute::query()->create(['code' => 'country', 'name' => ['ru' => 'Страна', 'en' => 'Country'], 'type' => 'select']);
    $country->options()->create(['code' => 'pt', 'label' => ['ru' => 'Португалия', 'en' => 'Portugal']]);
    $note = Attribute::query()->create(['code' => 'note', 'name' => ['ru' => 'Примечание', 'en' => 'Note'], 'type' => 'text', 'is_translatable' => true]);
    $set = AttributeSet::query()->create(['code' => 'apparel', 'name' => ['ru' => 'Одежда', 'en' => 'Apparel']]);
    $set->attributes()->sync([$country->id => ['is_required' => true, 'sort' => 0], $note->id => ['sort' => 1]]);

    $product = Product::factory()->configure()->create(['sku' => 'ATTR-1']);
    $other = Product::factory()->configure()->create(['slug' => ['en' => 'taken-slug']]);

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->fillForm(['attribute_set_id' => $set->id])
        ->assertFormFieldExists('attributes.country')
        ->assertFormFieldExists('attributes.note.en')
        ->fillForm(['attributes' => ['country' => 'pt', 'note' => ['ru' => 'Хлопок', 'en' => '']], 'meta' => ['title' => ['en' => 'SEO title', 'ru' => ''], 'description' => ['en' => 'About']]])
        ->call('save')
        ->assertHasNoFormErrors();

    $product->refresh();
    expect($product->attribute_set_id)->toBe($set->id)
        ->and($product->attributes)->toEqual(['country' => 'pt', 'note' => ['ru' => 'Хлопок']])
        ->and($product->meta['title'])->toBe(['en' => 'SEO title'])
        ->and($product->meta['description'])->toBe(['en' => 'About']);

    Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->fillForm(['slug' => ['en' => 'taken-slug']])
        ->call('save')
        ->assertHasFormErrors(['slug.en']);
    expect($other->fresh()->getTranslation('slug', 'en'))->toBe('taken-slug');
});
