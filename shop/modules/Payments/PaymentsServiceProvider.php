<?php

declare(strict_types=1);

namespace Crema\Payments;

use Crema\Payments\Contracts\PaymentProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentProvider::class, SimulatedPaymentProvider::class);
        $this->app->when(SimulatedPaymentProvider::class)->needs('$webhookUrl')->giveConfig('crema.payments.webhook_url');
        $this->app->when(WebhookSignature::class)->needs('$secret')->giveConfig('crema.payments.webhook_secret');
        $this->app->when(WebhookSignature::class)->needs('$toleranceSeconds')->giveConfig('crema.payments.tolerance_seconds');
    }

    public function boot(): void
    {
        Route::group([], __DIR__.'/routes.php');
    }
}
