<?php

use Illuminate\Support\Facades\Route;
use Modules\Pricing\Http\Api\V1\Controllers\Admin;
use Modules\Pricing\Http\Api\V1\Controllers\Store;

Route::prefix('store')->as('store.')->middleware('commerce.context')->group(function (): void {
    Route::get('prices', [Store\StorePriceController::class, 'index'])->middleware('throttle:120,1')->name('prices.index');
});

Route::prefix('admin')->as('admin.')->middleware(['auth:sanctum', 'idempotent'])->group(function (): void {
    Route::post('pricing/resolve', [Admin\PricingToolsController::class, 'resolve'])->name('pricing.resolve');

    Route::get('price-lists/{list}/prices', [Admin\PriceController::class, 'index'])->name('price-lists.prices.index');
    Route::post('price-lists/{list}/prices', [Admin\PriceController::class, 'store'])->name('price-lists.prices.store');
    Route::put('price-lists/{list}/prices', [Admin\PriceController::class, 'bulk'])->name('price-lists.prices.bulk');
    Route::get('price-lists/{list}/prices/{id}', [Admin\PriceController::class, 'showRecord'])->name('price-lists.prices.show');
    Route::patch('price-lists/{list}/prices/{id}', [Admin\PriceController::class, 'updateRecord'])->name('price-lists.prices.update');
    Route::delete('price-lists/{list}/prices/{id}', [Admin\PriceController::class, 'destroyRecord'])->name('price-lists.prices.destroy');

    Route::get('price-lists/{list}/assignments', [Admin\AssignmentController::class, 'index'])->name('price-lists.assignments.index');
    Route::post('price-lists/{list}/assignments', [Admin\AssignmentController::class, 'store'])->name('price-lists.assignments.store');
    Route::get('price-lists/{list}/assignments/{id}', [Admin\AssignmentController::class, 'showRecord'])->name('price-lists.assignments.show');
    Route::patch('price-lists/{list}/assignments/{id}', [Admin\AssignmentController::class, 'updateRecord'])->name('price-lists.assignments.update');
    Route::delete('price-lists/{list}/assignments/{id}', [Admin\AssignmentController::class, 'destroyRecord'])->name('price-lists.assignments.destroy');

    Route::apiResource('price-lists', Admin\PriceListController::class)->parameters(['price-lists' => 'id']);
    Route::apiResource('price-rules', Admin\PriceRuleController::class)->parameters(['price-rules' => 'id']);
});
