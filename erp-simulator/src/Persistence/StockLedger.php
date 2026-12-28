<?php

declare(strict_types=1);

namespace Crema\Erp\Persistence;

use Crema\Erp\Domain\Clock;
use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\MovementLine;

/** The only code that writes stock: posting a document and changing stock are one step (ER01, ER02). */
final readonly class StockLedger
{
    public function __construct(
        private Database $db,
        private NumberRanges $numbers,
        private MasterData $masterData,
        private Clock $clock,
    ) {}

    /**
     * @param  non-empty-list<MovementLine>  $lines
     * @return array{document: string, year: string}
     */
    public function post(
        array $lines,
        ?string $delivery = null,
        ?string $reversedDocument = null,
        string $text = '',
        ?string $date = null,
    ): array {
        return $this->db->transaction(function () use ($lines, $delivery, $reversedDocument, $text, $date): array {
            $date ??= $this->clock->today();
            $year = substr($date, 0, 4);
            $document = $this->numbers->next('material_document');

            $this->db->insert('material_document', [
                'material_document' => $document,
                'material_document_year' => $year,
                'goods_movement_code' => $lines[0]->type->goodsMovementCode(),
                'delivery_document' => $delivery,
                'reversed_document' => $reversedDocument,
                'header_text' => $text,
                'posting_date' => $date,
            ]);

            foreach ($lines as $index => $line) {
                $product = $this->masterData->product($line->material);
                $location = MasterData::storageLocation($product['product_type']);

                $this->move($line, $location, $product['base_unit']);
                $this->db->insert('material_document_item', [
                    'material_document' => $document,
                    'material_document_year' => $year,
                    'material_document_item' => (string) ($index + 1),
                    'goods_movement_type' => $line->type->value,
                    'material' => $line->material,
                    'plant' => MasterData::PLANT,
                    'storage_location' => $location,
                    'batch' => $line->batch,
                    'quantity' => $line->quantity,
                    'unit' => $product['base_unit'],
                ]);
            }

            return ['document' => $document, 'year' => $year];
        });
    }

    /** @return list<array{batch: string, quantity: string}> oldest first */
    public function batches(string $material): array
    {
        return array_map(
            static fn (array $row): array => ['batch' => (string) $row['batch'], 'quantity' => (string) $row['quantity']],
            $this->db->all('SELECT batch, quantity FROM stock WHERE material = ? ORDER BY id', [$material]),
        );
    }

    /** The next free batch of a day: B270309A, B270309B and so on. */
    public function nextBatch(string $date): string
    {
        $prefix = 'B'.str_replace('-', '', substr($date, 2));
        $suffix = 'A';

        while ($this->db->first('SELECT 1 FROM stock WHERE batch = ?', [$prefix.$suffix]) !== null) {
            $suffix = str_increment($suffix);
        }

        return $prefix.$suffix;
    }

    private function move(MovementLine $line, string $location, string $unit): void
    {
        if (preg_match('/^[A-Z0-9]{1,10}$/', $line->batch) !== 1) {
            throw DomainError::invalid('A batch has 1 to 10 capital letters or digits.');
        }
        if ($unit === 'EA' && str_contains($line->quantity, '.')) {
            throw DomainError::invalid("{$line->material} is counted in whole units.");
        }

        $key = [$line->material, MasterData::PLANT, $location, $line->batch];
        $where = 'material = ? AND plant = ? AND storage_location = ? AND batch = ?';
        $current = $this->db->value("SELECT quantity FROM stock WHERE {$where}", $key);
        $before = $current ?? '0';
        $after = $line->type->addsStock()
            ? Decimal::add($before, $line->quantity)
            : Decimal::subtract($before, $line->quantity);

        if (Decimal::compare($after, '0') < 0) {
            throw DomainError::notEnoughStock(
                "Batch {$line->batch} has {$before} {$unit} in stock. {$line->quantity} {$unit} requested.",
            );
        }

        if ($current === null) {
            $this->db->insert('stock', [
                'material' => $line->material, 'plant' => MasterData::PLANT, 'storage_location' => $location,
                'batch' => $line->batch, 'quantity' => Decimal::quantity($after),
            ]);

            return;
        }

        $this->db->run("UPDATE stock SET quantity = ? WHERE {$where}", [Decimal::quantity($after), ...$key]);
    }
}
