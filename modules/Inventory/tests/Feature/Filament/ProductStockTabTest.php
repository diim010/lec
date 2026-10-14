<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Domain\Models\ProductVariant;
use Modules\Catalog\Filament\Extensions\ProductFormExtensions;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Inventory\Application\Data\ReservationLine;
use Modules\Inventory\Application\Data\ReservationRequest;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Filament\Extensions\ProductStockTab;
use Modules\Inventory\Tests\Support\InventoryFixtures as F;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    // The application registers the tab (see the module report); the test does the same.
    ProductFormExtensions::tab(fn () => ProductStockTab::make(), sort: 30, key: 'inventory');
    $this->product = Product::factory()->active()->configure()->create(['sku' => 'TAB-1']);
    $this->variant = ProductVariant::query()->where('product_id', $this->product->id)->firstOrFail();
    $this->msk = F::warehouse(['code' => 'MSK']);
    $this->ber = F::warehouse(['code' => 'BER']);
});

afterEach(fn () => ProductFormExtensions::flush());

it('builds rows with totals per variant', function () {
    F::receive($this->msk, $this->variant, '10')->update(['low_stock_threshold' => '5']);
    F::receive($this->ber, $this->variant, '4');
    app(ReservationService::class)->reserve(new ReservationRequest(
        'sales.order', 1, [new ReservationLine(1, $this->variant->id, '3')],
    ));

    $method = new ReflectionMethod(ProductStockTab::class, 'data');
    $data = $method->invoke(null, $this->product);

    expect($data['saved'])->toBeTrue()->and($data['rows'])->toHaveCount(1);
    $row = $data['rows'][0];
    expect($row['sku'])->toBe('TAB-1')->and($row['on_hand'])->toBe('14.0000')->and($row['reserved'])->toBe('3.0000')->and($row['available'])->toBe('11.0000')
        ->and($row['items'])->toHaveCount(2)->and($row['url'])->toContain('TAB-1');

    $html = view('inventory::filament.product-stock', $data)->render();
    expect($html)->toContain('TAB-1', 'MSK', 'BER', '14', '11', __('inventory::product_tab.total'));
});

it('renders on the product edit page and reads nothing for an unsaved product', function () {
    $this->actingAs($this->superAdmin());
    F::receive($this->msk, $this->variant, '10');

    Livewire::test(EditProduct::class, ['record' => $this->product->public_id])->assertOk()->assertSee(__('inventory::product_tab.title'));

    $data = (new ReflectionMethod(ProductStockTab::class, 'data'))->invoke(null, new Product);
    expect($data)->toBe(['saved' => false, 'rows' => []])
        ->and(view('inventory::filament.product-stock', $data)->render())->toContain(__('inventory::product_tab.save_first'));
});

it('shows the tab only to users who may view stock', function () {
    $this->actingAs($this->userWithPermissions(['catalog.products.view', 'catalog.products.update']));

    Livewire::test(EditProduct::class, ['record' => $this->product->public_id])->assertOk()->assertDontSee(__('inventory::product_tab.title'));
});

it('lists a variant without stock', function () {
    $data = (new ReflectionMethod(ProductStockTab::class, 'data'))->invoke(null, $this->product);

    expect($data['rows'][0]['items'])->toBe([])->and($data['rows'][0]['available'])->toBe('0')
        ->and(view('inventory::filament.product-stock', $data)->render())->toContain(__('inventory::product_tab.no_stock'));
});
