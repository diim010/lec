<?php

use Illuminate\Support\Facades\Route;
use Modules\Tax\Http\Api\V1\Controllers\Admin;

Route::prefix('admin/tax')->as('admin.tax.')->middleware(['auth:sanctum', 'idempotent'])->group(function (): void {
    Route::post('calculate', [Admin\TaxToolsController::class, 'calculate'])->name('calculate');
    Route::get('matrix', [Admin\TaxToolsController::class, 'matrix'])->name('matrix');
    Route::post('validate-tax-id', [Admin\TaxToolsController::class, 'validateTaxId'])->name('validate-tax-id');

    foreach ([
        'zones' => Admin\TaxZoneController::class,
        'classes' => Admin\TaxClassController::class,
        'rates' => Admin\TaxRateController::class,
        'rules' => Admin\TaxRuleController::class,
    ] as $uri => $controller) {
        Route::apiResource($uri, $controller)->parameters([$uri => 'id']);
    }
});
