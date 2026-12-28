<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Crema\Catalog\CatalogServiceProvider;
use Crema\ControlDesk\ControlDeskServiceProvider;
use Crema\ErpIntegration\ErpIntegrationServiceProvider;
use Crema\Ordering\OrderingServiceProvider;
use Crema\Payments\PaymentsServiceProvider;

return [
    AppServiceProvider::class,
    CatalogServiceProvider::class,
    OrderingServiceProvider::class,
    PaymentsServiceProvider::class,
    ErpIntegrationServiceProvider::class,
    ControlDeskServiceProvider::class,
];
