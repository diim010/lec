<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

function variantsManager(Product $product)
{
    return Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]);
}

/** Two colors × three sizes with one excluded combination (red · L): 5 combinations. */
function shirtWithRule(): Product
{
    $product = F::product([
        'color' => ['type' => OptionType::Swatch, 'values' => ['red' => ['label' => ['ru' => 'Красный', 'en' => 'Red'], 'sku_suffix' => 'RD'], 'blue' => ['label' => ['ru' => 'Синий', 'en' => 'Blue'], 'sku_suffix' => 'BL']]],
        'size' => ['values' => ['s' => 'S', 'm' => 'M', 'l' => 'L']],
    ], 'SHIRT');

    SaveOptionRule::make()->handle($product, [
        'type' => OptionRuleType::Excludes,
        'condition' => ['option' => 'color', 'in' => ['red']],
        'target' => ['option' => 'size', 'values' => ['l']],
    ]);

    return $product->refresh();
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('shows the variants tab only for configurable products', function () {
    $configurable = shirtWithRule();
    $simple = Product::factory()->configure()->create();

    expect(VariantsRelationManager::canViewForRecord($configurable, EditProduct::class))->toBeTrue()
        ->and(VariantsRelationManager::canViewForRecord($simple, EditProduct::class))->toBeFalse()
        ->and(VariantsRelationManager::getBadge($configurable, EditProduct::class))->toBe('0');

    Livewire::test(EditProduct::class, ['record' => $configurable->public_id])->assertOk();
});

it('previews the plan with counts and creates only the missing variants', function () {
    $product = shirtWithRule();
    $preview = __('catalog::variants_ui.generate.summary', ['new' => 5, 'excluded' => 1, 'exists' => 0]);

    variantsManager($product)->assertSee(__('catalog::variants_ui.empty.heading'));

    $modal = variantsManager($product)
        ->mountAction(TestAction::make('generateVariants')->table())
        ->setActionData(['sku_template' => '{SKU}-{color}-{size}', 'activate' => true, 'deactivate_orphans' => false]);
    expect($modal->getMountedActionModalHtml())
        ->toContain(e($preview))
        ->toContain('SHIRT-RD-S')
        ->toContain(e(__('catalog::enums.variant_plan.excluded')));

    $modal->callMountedAction()->assertNotified(__('catalog::variants_ui.generate.done', ['count' => 5]));

    $variants = ProductVariant::query()->where('product_id', $product->id)->orderBy('id')->get();
    expect($variants)->toHaveCount(5)
        ->and($variants->pluck('sku')->all())->toBe(['SHIRT-RD-S', 'SHIRT-RD-M', 'SHIRT-BL-S', 'SHIRT-BL-M', 'SHIRT-BL-L'])
        ->and($variants->every(fn ($v) => $v->is_active))->toBeTrue();

    // Running it again is a no-op: everything already exists.
    $again = variantsManager($product)
        ->mountAction(TestAction::make('generateVariants')->table())
        ->setActionData(['sku_template' => '{SKU}-{color}-{size}', 'activate' => true, 'deactivate_orphans' => false]);
    expect($again->getMountedActionModalHtml())->toContain(e(__('catalog::variants_ui.generate.summary', ['new' => 0, 'excluded' => 1, 'exists' => 5])));

    $again->callMountedAction()->assertNotified(__('catalog::variants_ui.generate.done', ['count' => 0]));
    expect(ProductVariant::query()->where('product_id', $product->id)->count())->toBe(5);
});

it('can create variants inactive and deactivate orphans', function () {
    $product = shirtWithRule();
    variantsManager($product)
        ->callAction(TestAction::make('generateVariants')->table(), ['sku_template' => '{SKU}-{#}', 'activate' => false, 'deactivate_orphans' => false]);
    expect(ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->count())->toBe(0);

    // A new rule makes blue·M invalid: it becomes an orphan.
    SaveOptionRule::make()->handle($product, [
        'type' => OptionRuleType::Excludes,
        'condition' => ['option' => 'color', 'in' => ['blue']],
        'target' => ['option' => 'size', 'values' => ['m']],
    ]);
    ProductVariant::query()->where('product_id', $product->id)->update(['is_active' => true]);

    variantsManager($product->refresh())
        ->callAction(TestAction::make('generateVariants')->table(), ['sku_template' => '{SKU}-{#}', 'activate' => true, 'deactivate_orphans' => true]);

    $orphan = ProductVariant::query()->where('product_id', $product->id)->get()
        ->first(fn (ProductVariant $v): bool => ! $v->is_active);
    expect(ProductVariant::query()->where('product_id', $product->id)->where('is_active', false)->count())->toBe(1)->and($orphan)->not->toBeNull();
});

it('lists variants with their combination and edits them inline and in bulk', function () {
    $product = shirtWithRule();
    variantsManager($product)->callAction(TestAction::make('generateVariants')->table(), ['sku_template' => '{SKU}-{color}-{size}', 'activate' => true, 'deactivate_orphans' => false]);
    $variants = ProductVariant::query()->where('product_id', $product->id)->orderBy('id')->get();
    $first = $variants->first();

    $manager = variantsManager($product)->assertCanSeeTableRecords($variants)->assertSee('Красный');

    $manager->call('updateTableColumnState', 'is_active', (string) $first->getKey(), false);
    expect($first->fresh()->is_active)->toBeFalse();

    $manager->call('updateTableColumnState', 'weight_grams', (string) $first->getKey(), '120')
        ->call('updateTableColumnState', 'barcode', (string) $first->getKey(), '4600000000012');
    expect($first->fresh())->weight_grams->toBe(120)->barcode->toBe('4600000000012');

    $manager->callTableBulkAction('deactivate', $variants);
    expect(ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->count())->toBe(0);

    $manager->callTableBulkAction('activate', $variants);
    expect(ProductVariant::query()->where('product_id', $product->id)->where('is_active', false)->count())->toBe(0);
});

it('hides the generator from users who cannot create variants', function () {
    $product = shirtWithRule();
    $this->actingAs($this->userWithPermissions(['catalog.products.view', 'catalog.products.update', 'catalog.variants.view']));

    variantsManager($product)->assertActionHidden(TestAction::make('generateVariants')->table());
});
