<?php

declare(strict_types=1);

use Crema\Ordering\Http\CartController;
use Crema\Ordering\Http\CheckoutController;
use Crema\Ordering\Http\OrderController;
use Illuminate\Support\Facades\Route;

Route::get('/cart', [CartController::class, 'show'])->name('cart');
Route::post('/cart', [CartController::class, 'add']);
Route::patch('/cart/{sku}', [CartController::class, 'update']);
Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout');
Route::post('/checkout', [CheckoutController::class, 'store']);
Route::get('/orders/{number}', [OrderController::class, 'show'])->name('order');
Route::get('/orders/{number}/status', [OrderController::class, 'status'])->name('order.status');
