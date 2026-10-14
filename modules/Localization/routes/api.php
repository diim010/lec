<?php

use Illuminate\Support\Facades\Route;
use Modules\Localization\Http\Api\V1\Controllers\Admin;
use Modules\Localization\Http\Api\V1\Controllers\Store\StoreContextController;

Route::prefix('store')->as('store.')->middleware('commerce.context')->group(function (): void {
    Route::get('context', [StoreContextController::class, 'context'])->name('context');
    Route::get('currencies', [StoreContextController::class, 'currencies'])->name('currencies');
    Route::get('countries', [StoreContextController::class, 'countries'])->name('countries');
});

Route::prefix('admin')->as('admin.')->middleware(['auth:sanctum', 'idempotent'])->group(function (): void {
    Route::get('exchange-rates/convert', [Admin\ExchangeRateController::class, 'convert'])->name('exchange-rates.convert');

    foreach ([
        'locales' => Admin\LocaleController::class,
        'currencies' => Admin\CurrencyController::class,
        'exchange-rates' => Admin\ExchangeRateController::class,
        'countries' => Admin\CountryController::class,
        'channels' => Admin\ChannelController::class,
        'units' => Admin\UnitController::class,
    ] as $uri => $controller) {
        Route::apiResource($uri, $controller)->parameters([$uri => 'id']);
    }
});
