<?php

declare(strict_types=1);

use Crema\Payments\Http\PayController;
use Crema\Payments\Http\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/payments', PaymentWebhookController::class);
Route::post('/orders/{number}/pay', PayController::class)->middleware('web');
