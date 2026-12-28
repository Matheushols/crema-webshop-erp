<?php

declare(strict_types=1);

use Crema\Ordering\Contracts\Address;
use Crema\Ordering\Contracts\Checkout;
use Crema\Ordering\Contracts\Country;
use Crema\Ordering\Contracts\CustomerDetails;
use Crema\Ordering\Contracts\OutOfStock;
use Illuminate\Support\Str;

$app = require __DIR__.'/bootstrap.php';

try {
    $app->make(Checkout::class)->place(['FIL-ETHIO-1000' => 1], new CustomerDetails((string) Str::uuid7(), 'A', 'a@example.com', new Address('Example Street', '1', null, '1000', 'Brussels', Country::Belgium)));
    echo 'bought';
} catch (OutOfStock) {
    echo 'sold out';
}
