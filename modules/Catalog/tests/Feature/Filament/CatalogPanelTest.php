<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Catalog\Domain\Models\Product;
use Modules\Catalog\Filament\Resources\Products\Pages\CreateProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\EditProduct;
use Modules\Catalog\Filament\Resources\Products\Pages\ListProducts;
use Modules\Localization\Database\Seeders\LocalizationSeeder;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->seed(LocalizationSeeder::class);
    $this->actingAs($this->superAdmin());
});

it('renders the product list and forms', function () {
    $product = Product::factory()->configure()->create();

    Livewire::test(ListProducts::class)->assertOk()->assertCanSeeTableRecords([$product]);
    Livewire::test(CreateProduct::class)->assertOk();
    Livewire::test(EditProduct::class, ['record' => $product->public_id])->assertOk();
});
