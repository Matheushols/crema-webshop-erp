<?php

declare(strict_types=1);

namespace Crema\Ordering;

use App\Support\Money;
use Crema\Catalog\Contracts\CommittedQuantities;
use Crema\Ordering\Contracts\Checkout;
use Crema\Ordering\Contracts\CurrentCustomer;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Http\CookieCustomer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class OrderingServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Orders::class => EloquentOrders::class,
        CommittedQuantities::class => EloquentOrders::class,
        Checkout::class => PlaceOrder::class,
    ];

    public function register(): void
    {
        $this->app->scoped(CurrentCustomer::class, CookieCustomer::class);
        $this->app->when(PlaceOrder::class)->needs(Money::class)
            ->give(static fn (): Money => Money::of(config()->string('crema.shop.shipping')));
        $this->app->when(PlaceOrder::class)->needs('$reservationMinutes')->giveConfig('crema.shop.reservation_minutes');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/views', 'ordering');
        Route::middleware('web')->group(__DIR__.'/routes.php');
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new ExpireReservations)->everyMinute();
        });
    }
}
