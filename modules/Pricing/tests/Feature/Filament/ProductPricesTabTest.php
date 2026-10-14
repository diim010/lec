<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Application\Actions\GenerateVariants;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Extensions\ProductFormExtensions;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Tests\Support\OptionFixtures as OF;
use Modules\Localization\Database\Seeders\LocalizationSeeder;
use Modules\Pricing\Domain\Models\Price;
use Modules\Pricing\Filament\Extensions\ProductPricesTab;
use Modules\Pricing\Filament\Livewire\ProductPricesPanel;
use Modules\Pricing\Tests\Support\PricingFixtures as F;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());

    $this->product = OF::product(['size' => ['values' => ['m' => 'M', 'l' => 'L']]], 'TEE');
    GenerateVariants::make()->handle($this->product);
    $this->variants = ProductVariant::query()->where('product_id', $this->product->id)->orderBy('id')->get();
    $this->list = F::list('retail-rub');
    $this->eur = F::list('retail-eur', 'EUR', ['auto_convert' => true]);
    $this->other = F::variant('OTHER-PRODUCT');
});

afterEach(fn () => ProductFormExtensions::flush());

it('registers into the product form through the documented snippet', function () {
    ProductFormExtensions::tab(fn () => ProductPricesTab::make(), sort: 20, key: 'pricing');

    Livewire::withQueryParams(['tab' => 'pricing-prices::data::tab'])
        ->test(EditProduct::class, ['record' => $this->product->public_id])
        ->assertOk()
        ->assertSee(__('pricing::product_tab.title'));
});

it('hides the tab without the price permission', function () {
    $this->actingAs($this->userWithPermissions(['catalog.products.view', 'catalog.products.update']));
    ProductFormExtensions::tab(fn () => ProductPricesTab::make(), sort: 20, key: 'pricing');

    Livewire::test(EditProduct::class, ['record' => $this->product->public_id])->assertDontSee(__('pricing::product_tab.title'));
});

it('lists only the prices of this product and summarises coverage per list', function () {
    $mine = F::price($this->list, $this->variants[0], 100000);
    $tier = F::price($this->list, $this->variants[0], 90000, '10');
    $foreign = F::price($this->list, $this->other, 5000);

    Livewire::test(ProductPricesPanel::class, ['productId' => $this->product->id])
        ->assertCanSeeTableRecords([$mine, $tier])
        ->assertCanNotSeeTableRecords([$foreign])
        ->assertSee('retail-rub · RUB · 1/2')
        ->assertSee('retail-eur · EUR · 0/2');
});

it('edits prices inline and adds prices for the product variants only', function () {
    $price = F::price($this->list, $this->variants[0], 100000);
    $panel = fn () => Livewire::test(ProductPricesPanel::class, ['productId' => $this->product->id]);

    $panel()->call('updateTableColumnState', 'price_input', $price->getKey(), '1250.5');
    expect($price->refresh()->price->minor)->toBe(125050);

    $panel()->callAction(TestAction::make('add')->table(), [
        'price_list_id' => $this->eur->id, 'variant_id' => $this->variants[1]->id, 'min_quantity' => '1', 'amount' => '12.50', 'compare_at_amount' => null, 'valid_from' => null, 'valid_to' => null,
    ])->assertNotified();

    $added = Price::query()->where('price_list_id', $this->eur->id)->sole();
    expect($added->price->minor)->toBe(1250)->and($added->price->currency)->toBe('EUR');

    // a variant of another product is refused even if the request is forged
    $panel()->callAction(TestAction::make('add')->table(), [
        'price_list_id' => $this->list->id, 'variant_id' => $this->other->id, 'min_quantity' => '1', 'amount' => '1', 'compare_at_amount' => null, 'valid_from' => null, 'valid_to' => null,
    ]);
    expect(Price::query()->where('variant_id', $this->other->id)->exists())->toBeFalse();
});

it('cannot be pointed at another product and needs the view permission', function () {
    $component = Livewire::test(ProductPricesPanel::class, ['productId' => $this->product->id]);
    expect(fn () => $component->set('productId', $this->other->product_id))->toThrow(Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

    $this->actingAs($this->userWithPermissions(['catalog.products.view']));
    Livewire::test(ProductPricesPanel::class, ['productId' => $this->product->id])->assertForbidden();
});

it('shows the empty state for a product without prices', function () {
    Livewire::test(ProductPricesPanel::class, ['productId' => $this->product->id])->assertSee(__('pricing::product_tab.empty.heading'));
});
