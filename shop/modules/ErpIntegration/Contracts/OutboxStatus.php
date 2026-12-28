<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

enum OutboxStatus: string
{
    case Pending = 'PENDING';
    case Sent = 'SENT';
    case Stopped = 'STOPPED';
}
