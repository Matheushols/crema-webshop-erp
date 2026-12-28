<?php

declare(strict_types=1);

use Crema\Erp\BasicAuth;
use Crema\Erp\Kernel;
use Crema\Erp\OData\Api;

require dirname(__DIR__).'/vendor/autoload.php';

Api::create(
    Kernel::fromEnvironment(),
    new BasicAuth(Kernel::env('ERP_API_USER'), Kernel::env('ERP_API_PASSWORD')),
)->run();
