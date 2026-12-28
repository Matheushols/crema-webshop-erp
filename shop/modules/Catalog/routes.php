<?php

declare(strict_types=1);

use Crema\Catalog\Http\ProductAdminController;
use Crema\Catalog\Http\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index'])->name('shop');
Route::get('/products/{sku}', [StorefrontController::class, 'show'])->name('product');

Route::middleware('auth')->prefix('control')->group(function (): void {
    Route::get('/products', [ProductAdminController::class, 'index'])->name('control.products');
    Route::patch('/products/{sku}', [ProductAdminController::class, 'update'])->middleware('role:catalogue');
});
