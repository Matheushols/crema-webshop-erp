<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Crema\Catalog\CatalogServiceProvider;
use Crema\Ordering\OrderingServiceProvider;

return [
    AppServiceProvider::class,
    CatalogServiceProvider::class,
    OrderingServiceProvider::class,
];
