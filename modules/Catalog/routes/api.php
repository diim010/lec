<?php

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\Api\V1\Controllers\Admin;
use Modules\Catalog\Http\Api\V1\Controllers\Store;

Route::prefix('store')->as('store.')->middleware('commerce.context')->group(function (): void {
    Route::get('products', [Store\StoreProductController::class, 'index'])->name('products.index');
    Route::get('products/{idOrSlug}', [Store\StoreProductController::class, 'show'])->name('products.show');
    Route::post('products/{idOrSlug}/configure', [Store\StoreProductController::class, 'configure'])->middleware('throttle:60,1')->name('products.configure');
    Route::get('categories', [Store\StoreCategoryController::class, 'index'])->name('categories.index');
    Route::get('categories/{idOrSlug}', [Store\StoreCategoryController::class, 'show'])->name('categories.show');
    Route::get('brands', [Store\StoreCategoryController::class, 'brands'])->name('brands.index');
});

Route::prefix('admin')->as('admin.')->middleware(['auth:sanctum', 'idempotent'])->group(function (): void {
    Route::post('products/{id}/publish', [Admin\ProductController::class, 'publish'])->name('products.publish');
    Route::post('products/{id}/archive', [Admin\ProductController::class, 'archive'])->name('products.archive');
    Route::get('products/{product}/options', [Admin\ProductOptionsController::class, 'show'])->name('products.options.show');
    Route::put('products/{product}/options', [Admin\ProductOptionsController::class, 'replace'])->name('products.options.replace');
    Route::get('products/{product}/variants', [Admin\VariantController::class, 'index'])->name('products.variants.index');
    Route::post('products/{product}/variants/generate', [Admin\VariantController::class, 'generate'])->name('products.variants.generate');
    Route::get('products/{product}/rules', [Admin\OptionRuleController::class, 'index'])->name('products.rules.index');
    Route::post('products/{product}/rules', [Admin\OptionRuleController::class, 'store'])->name('products.rules.store');
    Route::patch('products/{product}/rules/{rule}', [Admin\OptionRuleController::class, 'update'])->name('products.rules.update');
    Route::delete('products/{product}/rules/{rule}', [Admin\OptionRuleController::class, 'destroy'])->name('products.rules.destroy');

    Route::patch('variants/bulk', [Admin\VariantController::class, 'bulk'])->name('variants.bulk');
    Route::patch('variants/{variant}', [Admin\VariantController::class, 'update'])->name('variants.update');
    Route::delete('variants/{variant}', [Admin\VariantController::class, 'destroy'])->name('variants.destroy');

    Route::post('categories/{id}/move', [Admin\CategoryController::class, 'move'])->name('categories.move');

    Route::get('options/{option}/values', [Admin\OptionValueController::class, 'index'])->name('options.values.index');
    Route::post('options/{option}/values', [Admin\OptionValueController::class, 'store'])->name('options.values.store');
    Route::patch('options/{option}/values/{value}', [Admin\OptionValueController::class, 'update'])->name('options.values.update');
    Route::delete('options/{option}/values/{value}', [Admin\OptionValueController::class, 'destroy'])->name('options.values.destroy');

    foreach ([
        'products' => Admin\ProductController::class,
        'categories' => Admin\CategoryController::class,
        'brands' => Admin\BrandController::class,
        'options' => Admin\OptionController::class,
        'attributes' => Admin\AttributeController::class,
    ] as $uri => $controller) {
        Route::apiResource($uri, $controller)->parameters([$uri => 'id']);
    }
});
