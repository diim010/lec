<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Api\V1\Controllers\AuthTokenController;

Route::prefix('auth')->as('auth.')->group(function (): void {
    Route::post('token', [AuthTokenController::class, 'store'])->middleware('throttle:10,1')->name('token.store');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [AuthTokenController::class, 'show'])->name('me');
        Route::delete('token', [AuthTokenController::class, 'destroy'])->name('token.destroy');
    });
});
