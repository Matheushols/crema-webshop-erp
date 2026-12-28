<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

final class DateFormat
{
    public static function toOData(string $date): string
    {
        return '/Date('.(new \DateTimeImmutable($date, new \DateTimeZone('UTC')))->getTimestamp().'000)/';
    }
}
