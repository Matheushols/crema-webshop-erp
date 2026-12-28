<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

enum OrderStatus: string
{
    case Reserved = 'RESERVED';
    case Expired = 'EXPIRED';
    case Paid = 'PAID';
    case SentToErp = 'SENT_TO_ERP';
    case Shipped = 'SHIPPED';
    case Completed = 'COMPLETED';

    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Reserved => $next === self::Expired || $next === self::Paid,
            self::Paid => $next === self::SentToErp,
            self::SentToErp => $next === self::Shipped,
            self::Shipped => $next === self::Completed,
            self::Expired, self::Completed => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Reserved => 'Waiting for payment',
            self::Expired => 'Expired',
            self::Paid => 'Paid',
            self::SentToErp => 'In preparation',
            self::Shipped => 'Shipped',
            self::Completed => 'Completed',
        };
    }
}
