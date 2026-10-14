<?php

use Illuminate\Support\Facades\Route;
use Modules\Customer\Http\Api\V1\Controllers\Admin;

Route::prefix('admin')->as('admin.')->middleware(['auth:sanctum', 'idempotent'])->group(function (): void {
    Route::post('customers/{id}/anonymize', [Admin\CustomerController::class, 'anonymize'])->name('customers.anonymize');
    Route::post('customers/{id}/restore', [Admin\CustomerController::class, 'restore'])->name('customers.restore');
    Route::get('customers/{id}/export', [Admin\CustomerController::class, 'export'])->name('customers.export');
    Route::apiResource('customers', Admin\CustomerController::class)->parameters(['customers' => 'id']);

    Route::apiResource('customers.addresses', Admin\CustomerAddressController::class)->parameters(['customers' => 'customer', 'addresses' => 'address']);

    Route::apiResource('customer-groups', Admin\CustomerGroupController::class)->parameters(['customer-groups' => 'id']);
});
