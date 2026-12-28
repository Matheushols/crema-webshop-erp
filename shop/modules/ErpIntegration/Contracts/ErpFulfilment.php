<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

enum ErpFulfilment
{
    case Open;
    case Shipped;
    case Billed;
}
