<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Api\V1\Controllers\Admin;

Route::prefix('admin')->as('admin.')->middleware(['auth:sanctum', 'idempotent'])->group(function (): void {
    Route::apiResource('warehouses', Admin\WarehouseController::class)->parameters(['warehouses' => 'id']);

    Route::get('channels/{channelId}/warehouses', [Admin\ChannelWarehouseController::class, 'show'])->whereNumber('channelId')->name('channels.warehouses.show');
    Route::put('channels/{channelId}/warehouses', [Admin\ChannelWarehouseController::class, 'update'])->whereNumber('channelId')->name('channels.warehouses.update');

    Route::post('stock/receive', [Admin\StockOperationController::class, 'receive'])->name('stock.receive');
    Route::post('stock/adjust', [Admin\StockOperationController::class, 'adjust'])->name('stock.adjust');
    Route::post('stock/transfer', [Admin\StockOperationController::class, 'transfer'])->name('stock.transfer');
    Route::apiResource('stock', Admin\StockItemController::class)->only(['index', 'show', 'update'])->parameters(['stock' => 'id']);

    Route::apiResource('stock-movements', Admin\StockMovementController::class)->only(['index', 'show'])->parameters(['stock-movements' => 'id']);
});
