<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

/** ER05: oldest batch first. */
final class BatchPicker
{
    /**
     * @param  list<array{batch: string, quantity: string}>  $batches  oldest first
     * @return list<array{batch: string, quantity: string}>
     */
    public static function pick(string $material, string $requested, array $batches): array
    {
        $open = $requested;
        $available = '0';
        $picks = [];

        foreach ($batches as $batch) {
            $available = Decimal::add($available, $batch['quantity']);

            if (Decimal::compare($open, '0') <= 0 || Decimal::compare($batch['quantity'], '0') <= 0) {
                continue;
            }

            $take = Decimal::compare($batch['quantity'], $open) < 0 ? $batch['quantity'] : $open;
            $picks[] = ['batch' => $batch['batch'], 'quantity' => Decimal::quantity($take)];
            $open = Decimal::subtract($open, $take);
        }

        if (Decimal::compare($open, '0') > 0) {
            throw DomainError::notEnoughStock(sprintf(
                'Material %s has %s in stock. %s requested.',
                $material, Decimal::quantity($available), Decimal::quantity($requested),
            ));
        }

        return $picks;
    }
}
