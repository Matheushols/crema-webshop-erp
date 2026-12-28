<?php

declare(strict_types=1);

namespace Crema\Catalog;

use Crema\Catalog\Contracts\Availability;
use Crema\Catalog\Contracts\Products;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class CatalogServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Products::class => EloquentProducts::class,
        Availability::class => StockAvailability::class,
    ];

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/views', 'catalog');
        Route::middleware('web')->group(__DIR__.'/routes.php');
    }
}
