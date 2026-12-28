<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
DB::connection()->getPdo();

// Everybody starts at the same moment.
time_sleep_until(max(microtime(true) + 0.001, (float) $argv[2]));

return $app;
