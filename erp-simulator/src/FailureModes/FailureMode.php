<?php

declare(strict_types=1);

namespace Crema\Erp\FailureModes;

enum FailureMode: string
{
    case Slow = 'slow';
    case Unavailable = 'unavailable';
    case LostResponse = 'lost_response';
    case CsrfExpired = 'csrf_expired';
    case StockLocked = 'stock_locked';

    public function effect(): string
    {
        return match ($this) {
            self::Slow => 'Adds latency to each response',
            self::Unavailable => 'Returns 503',
            self::LostResponse => 'Saves the document, then drops the connection',
            self::CsrfExpired => 'Invalidates tokens early',
            self::StockLocked => 'Refuses goods movements for a while',
        };
    }
}
