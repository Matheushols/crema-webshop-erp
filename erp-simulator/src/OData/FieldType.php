<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

enum FieldType
{
    case Text;
    case Decimal;
    case Date;
    case Flag;

    public function format(?string $value): string|bool|null
    {
        return match ($this) {
            self::Text, self::Decimal => $value ?? '',
            self::Date => $value === null ? null : DateFormat::toOData($value),
            self::Flag => $value === 'X',
        };
    }

    /** Decimals are stored as text, so comparing them in a filter would lie. */
    public function filterable(): bool
    {
        return $this === self::Text || $this === self::Date;
    }
}
