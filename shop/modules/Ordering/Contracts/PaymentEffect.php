<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

enum PaymentEffect
{
    case OrderPaid;
    case ArrivedAfterExpiry;
    case OrderAlreadyPaid;
}
