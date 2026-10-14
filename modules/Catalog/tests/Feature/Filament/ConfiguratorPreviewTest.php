<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Application\Actions\SaveOptionRule;
use Modules\Catalog\Application\Data\VariantGenerationOptions;
use Modules\Catalog\Domain\Enums\OptionRuleType;
use Modules\Catalog\Domain\Enums\OptionType;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Filament\Support\ConfiguratorState;
use Modules\Catalog\Tests\Support\OptionFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

/**
 * T-shirt: color × size variants, material (not variant-defining) and engraving that is shown only
 * for organic cotton; red XL does not exist.
 */
function configuratorShirt(): Product
{
    $product = F::product([
        'color' => ['type' => OptionType::Swatch, 'values' => [
            'red' => ['label' => ['ru' => 'Красный', 'en' => 'Red'], 'swatch' => '#dc2626', 'price_modifier_type' => 'fixed', 'price_modifier_amounts' => ['RUB' => 15000]],
            'blue' => ['label' => ['ru' => 'Синий', 'en' => 'Blue'], 'swatch' => '#2563eb'],
        ]],
        'size' => ['values' => ['m' => 'M', 'xl' => 'XL']],
        'material' => ['type' => OptionType::Radio, 'variant' => false, 'values' => ['cotton' => 'Cotton', 'organic' => ['label' => ['ru' => 'Органик', 'en' => 'Organic'], 'price_modifier_type' => 'percent', 'price_modifier_percent' => '10']]],
        'engraving' => ['type' => OptionType::Text, 'required' => false, 'variant' => false, 'config' => ['max_length' => 5]],
    ], 'TSHIRT');

    SaveOptionRule::make()->handle($product, [
        'type' => OptionRuleType::Excludes,
        'condition' => ['option' => 'color', 'in' => ['red']],
        'target' => ['option' => 'size', 'values' => ['xl']],
        'message' => ['ru' => 'Красной нет в XL', 'en' => 'No red in XL'],
    ]);
    SaveOptionRule::make()->handle($product, [
        'type' => OptionRuleType::ShowsIf,
        'condition' => ['option' => 'material', 'in' => ['organic']],
        'target' => ['option' => 'engraving'],
    ]);
    GenerateVariants::make()->handle($product->refresh(), new VariantGenerationOptions(skuTemplate: '{SKU}-{color}-{size}'));

    return $product->refresh();
}

function configuratorModal(Product $product, array $data)
{
    return Livewire::test(EditProduct::class, ['record' => $product->public_id])
        ->mountAction('configurator')
        ->setActionData($data);
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
    app()->setLocale('en');
});

it('resolves the SKU and modifiers of a selection through the real resolver', function () {
    $product = configuratorShirt();

    $resolved = ConfiguratorState::resolve($product, ['color' => 'red', 'size' => 'm', 'material' => 'cotton'], 'RUB');

    expect($resolved->isValid)->toBeTrue()
        ->and($resolved->sku)->toBe('TSHIRT-RED-M')
        ->and($resolved->priceModifiers)->toHaveCount(1)
        ->and($resolved->priceModifiers[0]->fixed->minor)->toBe(15000);

    $invalid = ConfiguratorState::resolve($product, ['color' => 'red', 'size' => 'xl', 'material' => 'cotton'], 'RUB');
    expect($invalid->isValid)->toBeFalse()->and($invalid->errors)->not->toBeEmpty();
});

it('shows the resolved SKU and marks a valid configuration in the slide-over', function () {
    $product = configuratorShirt();

    $html = configuratorModal($product, ['currency' => 'RUB', 'quantity' => 1, 'selections' => ['color' => 'blue', 'size' => 'm', 'material' => 'cotton']])
        ->getMountedActionModalHtml();

    expect($html)
        ->toContain('TSHIRT-BLUE-M')
        ->toContain(e(__('catalog::products_ui.configurator.valid')))
        ->toContain('Blue');
});

it('hides the engraving field until a rule shows it', function () {
    $product = configuratorShirt();
    $engraving = 'Engraving';

    $hidden = configuratorModal($product, ['currency' => 'RUB', 'quantity' => 1, 'selections' => ['color' => 'blue', 'size' => 'm', 'material' => 'cotton']])
        ->getMountedActionModalHtml();
    expect($hidden)->not->toContain($engraving);

    $shown = configuratorModal($product, ['currency' => 'RUB', 'quantity' => 1, 'selections' => ['color' => 'blue', 'size' => 'm', 'material' => 'organic']])
        ->getMountedActionModalHtml();
    expect($shown)->toContain($engraving)->toContain(e(__('catalog::products_ui.configurator.valid')));
});

it('reports rule violations and drops stale selections of hidden options', function () {
    $product = configuratorShirt();

    $invalid = configuratorModal($product, ['currency' => 'RUB', 'quantity' => 1, 'selections' => ['color' => 'red', 'size' => 'xl', 'material' => 'cotton']])
        ->getMountedActionModalHtml();
    expect($invalid)->toContain(e(__('catalog::products_ui.configurator.invalid')))->toContain('No red in XL');

    // Engraving typed earlier, then the material switched back: the hidden field must not produce errors.
    $stale = ConfiguratorState::resolve($product, ['color' => 'blue', 'size' => 'm', 'material' => 'cotton', 'engraving' => 'ABC'], 'RUB');
    expect($stale->isValid)->toBeTrue()->and($stale->errors)->toBe([]);
});

it('offers only configurable products the preview', function () {
    $simple = Product::factory()->configure()->create();

    Livewire::test(EditProduct::class, ['record' => $simple->public_id])->assertActionHidden('configurator');
    Livewire::test(EditProduct::class, ['record' => configuratorShirt()->public_id])->assertActionVisible('configurator');
});
