<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LowStockController;
use App\Http\Controllers\Api\ProductStockController;
use App\Http\Controllers\Api\StockMovementController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    // Story 5: semua role boleh lihat daftar produk, isi stok tetap dibatasi scope gudang.
    Route::get('/products', [ProductStockController::class, 'index'])
        ->middleware('role:staff,manager,purchasing,auditor');

    // Story 4 (BE-14): daftar produk di bawah reorder level untuk purchasing & manager.
    Route::get('/stocks/low', [LowStockController::class, 'index'])
        ->middleware('role:purchasing,manager');

    // Story 6 (BE-13): riwayat movement per produk untuk auditor & manager (read-only).
    Route::get('/products/{product}/movements', [StockMovementController::class, 'index'])
        ->middleware('role:auditor,manager');

    // Story 1 & 2: barang masuk/keluar untuk staff & manager.
    Route::post('/movements/in', [StockMovementController::class, 'storeIn'])
        ->middleware('role:staff,manager');
    Route::post('/movements/out', [StockMovementController::class, 'storeOut'])
        ->middleware('role:staff,manager');

    // Story 3 & BE-11: transfer & adjust khusus manager.
    Route::post('/movements/transfer', [StockMovementController::class, 'storeTransfer'])
        ->middleware('role:manager');
    Route::post('/movements/adjust', [StockMovementController::class, 'storeAdjust'])
        ->middleware('role:manager');
});
