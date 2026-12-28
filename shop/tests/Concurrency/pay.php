<?php

declare(strict_types=1);

use App\Support\Money;
use Crema\Ordering\Contracts\PaymentConfirmation;
use Crema\Payments\RecordPayment;

$app = require __DIR__.'/bootstrap.php';

echo $app->make(RecordPayment::class)->handle(new PaymentConfirmation('evt_parallel', $argv[3], Money::of($argv[4]), now()))->value;
