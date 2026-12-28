<?php

declare(strict_types=1);

use Crema\Erp\BasicAuth;
use Crema\Erp\Console\Console;
use Crema\Erp\Kernel;

require dirname(__DIR__).'/vendor/autoload.php';

Console::create(
    Kernel::fromEnvironment(),
    new BasicAuth(Kernel::env('ERP_CONSOLE_USER'), Kernel::env('ERP_CONSOLE_PASSWORD')),
)->run();
