<?php

use App\Http\Controllers\Api\ProductStockController;
use App\Http\Controllers\Api\StockMovementController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/products', [ProductStockController::class, 'index']);
    Route::get('/products/{product}/movements', [StockMovementController::class, 'index']);

    Route::post('/movements/in', [StockMovementController::class, 'storeIn']);
    Route::post('/movements/out', [StockMovementController::class, 'storeOut']);
    Route::post('/movements/transfer', [StockMovementController::class, 'storeTransfer']);
    Route::post('/movements/adjust', [StockMovementController::class, 'storeAdjust']);
});
