<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\MovementLine;
use Crema\Erp\Domain\MovementType;
use Crema\Erp\Persistence\StockLedger;

/** A movement posted directly, such as an inventory difference or a goods receipt. */
final readonly class PostGoodsMovement
{
    public function __construct(private StockLedger $ledger) {}

    /**
     * @param  list<array{type: string, material: string, batch: string, quantity: string}>  $items
     * @return array{document: string, year: string}
     */
    public function handle(array $items, string $text = ''): array
    {
        $lines = array_map(static function (array $item): MovementLine {
            $type = MovementType::tryFrom($item['type'])
                ?? throw DomainError::invalid("Movement type {$item['type']} is not configured.");

            if ($type->belongsToDelivery()) {
                throw DomainError::invalid("Movement type {$type->value} is posted only through a delivery.");
            }

            return new MovementLine(
                $type, $item['material'], $item['batch'], Decimal::positive($item['quantity'], 'QuantityInEntryUnit'),
            );
        }, $items);

        if ($lines === []) {
            throw DomainError::invalid('A material document needs at least one item.');
        }

        return $this->ledger->post($lines, text: $text);
    }
}
