<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Database\Seeders\CatalogSeeder;
use Modules\Catalog\Domain\Enums\ProductStatus;
use Modules\Catalog\Domain\Enums\ProductType;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Domain\Models\AttributeSet;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Domain\Models\Category;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Attributes\Pages\ManageAttributes;
use Modules\Catalog\Filament\Resources\AttributeSets\Pages\ManageAttributeSets;
use Modules\Catalog\Filament\Resources\Brands\Pages\ManageBrands;
use Modules\Catalog\Filament\Resources\Categories\Pages\ManageCategories;
use Modules\Catalog\Filament\Resources\Options\Pages\EditOption;
use Modules\Catalog\Filament\Resources\Options\Pages\ListOptions;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\ListProducts;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('seeds a demo catalog idempotently and renders every screen on it', function () {
    $this->seed(CatalogSeeder::class);

    $counts = fn (): array => [Product::query()->count(), Category::query()->count(), Option::query()->count(), Brand::query()->count(), Attribute::query()->count()];
    $before = $counts();

    $tshirt = Product::query()->where('sku', 'TSH-CLASSIC')->firstOrFail();
    expect($before[0])->toBeGreaterThanOrEqual(31)
        ->and($tshirt->type)->toBe(ProductType::Configurable)->and($tshirt->status)->toBe(ProductStatus::Active)
        ->and($tshirt->variants()->count())->toBe(15)
        ->and($tshirt->optionRules()->count())->toBe(2)
        ->and(Category::query()->where('depth', 2)->count())->toBe(4)
        ->and(Brand::query()->count())->toBe(3);

    $this->seed(CatalogSeeder::class);
    expect($counts())->toBe($before);

    Livewire::test(ListProducts::class)->assertOk();
    Livewire::test(EditProduct::class, ['record' => $tshirt->public_id])->assertOk()->assertFormSet(['sku' => 'TSH-CLASSIC']);
    Livewire::test(ListOptions::class)->assertOk();
    Livewire::test(EditOption::class, ['record' => Option::query()->where('code', 'color')->value('public_id')])->assertOk();
    Livewire::test(ManageCategories::class)->assertOk();
    Livewire::test(ManageBrands::class)->assertOk();
    Livewire::test(ManageAttributes::class)->assertOk();
    Livewire::test(ManageAttributeSets::class)->assertOk();
});

it('shows the category tree indented and moves a branch, re-pathing its subtree', function () {
    $clothing = Category::factory()->create(['name' => ['ru' => 'Одежда', 'en' => 'Clothing']]);
    $men = Category::factory()->under($clothing)->create(['name' => ['ru' => 'Мужское', 'en' => 'Men']]);
    $tshirts = Category::factory()->under($men)->create(['name' => ['ru' => 'Футболки', 'en' => 'T-shirts']]);
    $home = Category::factory()->create(['name' => ['ru' => 'Дом', 'en' => 'Home']]);

    $list = Livewire::test(ManageCategories::class)->assertCanSeeTableRecords([$clothing, $men, $tshirts, $home], inOrder: false);
    $ids = $list->instance()->getTableRecords()->pluck('id')->all();
    expect(array_search($clothing->id, $ids))->toBeLessThan(array_search($men->id, $ids))
        ->and(array_search($men->id, $ids))->toBeLessThan(array_search($tshirts->id, $ids));

    $list->callTableAction('move', $men, ['parent_id' => $home->id])->assertHasNoTableActionErrors();

    expect($men->fresh()->parent_id)->toBe($home->id)
        ->and($tshirts->fresh()->path)->toBe("/{$home->id}/{$men->id}/{$tshirts->id}/")
        ->and($tshirts->fresh()->depth)->toBe(2);

    // A branch cannot move into itself.
    Livewire::test(ManageCategories::class)->callTableAction('move', $home, ['parent_id' => $tshirts->id]);
    expect($home->fresh()->parent_id)->toBeNull();
});

it('reorders siblings and creates categories at the end of their parent', function () {
    $first = Category::factory()->create(['position' => 0]);
    $second = Category::factory()->create(['position' => 1]);

    Livewire::test(ManageCategories::class)
        ->assertTableActionHidden('moveUp', $first)
        ->assertTableActionVisible('moveDown', $first)
        ->callTableAction('moveDown', $first);
    expect($first->fresh()->position)->toBe(1)->and($second->fresh()->position)->toBe(0);

    Livewire::test(ManageCategories::class)
        ->callTableAction('addChild', $second, ['name' => ['ru' => 'Подкатегория', 'en' => ''], 'parent_id' => $second->id, 'is_active' => true])
        ->assertHasNoTableActionErrors();
    $child = Category::query()->where('parent_id', $second->id)->sole();
    expect($child->getTranslations('name'))->toBe(['ru' => 'Подкатегория'])->and($child->depth)->toBe(1)->and($child->slug)->not->toBeEmpty();

    Livewire::test(ManageCategories::class)->callAction('create', ['name' => ['ru' => 'Корневая'], 'parent_id' => null, 'is_active' => true])->assertHasNoActionErrors();
    expect(Category::query()->whereNull('parent_id')->count())->toBe(3);
});

it('blocks deleting a category that still has children', function () {
    $parent = Category::factory()->create();
    Category::factory()->under($parent)->create();
    $leaf = Category::factory()->create();

    Livewire::test(ManageCategories::class)
        ->assertTableActionDisabled('delete', $parent)
        ->callTableAction('delete', $leaf);

    expect(Category::query()->whereKey($leaf->id)->exists())->toBeFalse()->and(Category::query()->whereKey($parent->id)->exists())->toBeTrue();
});

it('manages brands in a modal and validates the unique code', function () {
    Livewire::test(ManageBrands::class)
        ->callAction('create', ['name' => ['ru' => 'Норд', 'en' => 'Nord'], 'code' => 'nord', 'is_active' => true])
        ->assertHasNoActionErrors();

    $brand = Brand::query()->where('code', 'nord')->sole();
    expect($brand->getTranslation('name', 'en'))->toBe('Nord')->and($brand->getTranslation('slug', 'ru'))->toBe('nord');

    Livewire::test(ManageBrands::class)
        ->callAction('create', ['name' => ['ru' => 'Дубль'], 'code' => 'nord'])
        ->assertHasActionErrors(['code']);

    Livewire::test(ManageBrands::class)->assertCanSeeTableRecords([$brand])
        ->callTableAction('edit', $brand, ['name' => ['ru' => 'Норд+', 'en' => 'Nord+'], 'code' => 'nord', 'is_active' => false]);
    expect($brand->fresh()->is_active)->toBeFalse();
});

it('creates attributes with choices and attribute sets with grouped attributes', function () {
    Livewire::test(ManageAttributes::class)
        ->callAction('create', [
            'name' => ['ru' => 'Страна', 'en' => 'Country'], 'code' => 'country', 'type' => 'select', 'is_filterable' => true,
            'options' => [
                ['code' => 'ru', 'label' => ['ru' => 'Россия', 'en' => 'Russia']],
                ['code' => 'tr', 'label' => ['ru' => 'Турция', 'en' => '']],
            ],
        ])
        ->assertHasNoActionErrors();

    $attribute = Attribute::query()->where('code', 'country')->sole();
    expect($attribute->is_filterable)->toBeTrue()->and($attribute->options)->toHaveCount(2)
        ->and($attribute->options[1]->getTranslations('label'))->toBe(['ru' => 'Турция']);

    $weight = Attribute::query()->create(['code' => 'weight', 'name' => ['ru' => 'Вес'], 'type' => 'number', 'unit_code' => 'kg']);

    Livewire::test(ManageAttributeSets::class)
        ->callAction('create', [
            'name' => ['ru' => 'Одежда', 'en' => 'Apparel'], 'code' => 'apparel',
            'set_attributes' => [
                ['attribute_id' => $attribute->id, 'group_code' => 'origin', 'is_required' => true],
                ['attribute_id' => $weight->id, 'group_code' => 'general', 'is_required' => false],
            ],
        ])
        ->assertHasNoActionErrors();

    $set = AttributeSet::query()->where('code', 'apparel')->sole();
    expect($set->attributes->map(fn ($a) => [$a->code, $a->pivot->group_code, (bool) $a->pivot->is_required, $a->pivot->sort])->all())
        ->toBe([['country', 'origin', true, 0], ['weight', 'general', false, 1]]);

    Livewire::test(ManageAttributeSets::class)
        ->mountTableAction('edit', $set)
        ->assertTableActionDataSet(fn (array $data): bool => count($data['set_attributes']) === 2 && $data['code'] === 'apparel');
});

it('requires catalog permissions per resource', function () {
    $this->actingAs($this->userWithPermissions(['catalog.products.view']));

    foreach ([ManageCategories::class, ManageBrands::class, ManageAttributes::class, ManageAttributeSets::class] as $page) {
        Livewire::test($page)->assertForbidden();
    }

    $this->actingAs($this->userWithPermissions(['catalog.categories.view', 'catalog.brands.view']));
    Livewire::test(ManageCategories::class)->assertOk()->assertActionHidden('create');
    Livewire::test(ManageBrands::class)->assertOk();
});
