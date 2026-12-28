<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

/** ER07: overall status of a sales order. */
enum ProcessStatus: string
{
    case NotStarted = 'A';
    case Partial = 'B';
    case Complete = 'C';

    /** @param list<array{rejected: bool, delivered: bool, issued: bool}> $items */
    public static function of(array $items): self
    {
        $active = array_filter($items, static fn (array $item): bool => ! $item['rejected']);

        return match (true) {
            array_all($active, static fn (array $item): bool => $item['issued']) => self::Complete,
            array_any($active, static fn (array $item): bool => $item['delivered']) => self::Partial,
            default => self::NotStarted,
        };
    }
}
