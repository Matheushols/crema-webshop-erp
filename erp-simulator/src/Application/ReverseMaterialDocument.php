<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\MovementLine;
use Crema\Erp\Domain\MovementType;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\SalesOrders;
use Crema\Erp\Persistence\StockLedger;

/** ER03: a posted document is never changed. A new document takes it back. */
final readonly class ReverseMaterialDocument
{
    public function __construct(private Database $db, private StockLedger $ledger, private SalesOrders $orders) {}

    /** @return array{document: string, year: string} */
    public function handle(string $document, string $year): array
    {
        return $this->db->transaction(function () use ($document, $year): array {
            $header = $this->db->first(
                'SELECT * FROM material_document WHERE material_document = ? AND material_document_year = ?',
                [$document, $year],
            ) ?? throw DomainError::notFound("Material document {$document}/{$year} does not exist.");

            if ($this->db->first('SELECT 1 FROM material_document WHERE reversed_document = ?', [$document]) !== null) {
                throw DomainError::documentStatus("Material document {$document} is already reversed.");
            }

            $lines = array_map(static function (array $item) use ($document): MovementLine {
                $type = MovementType::from((string) $item['goods_movement_type']);

                return new MovementLine(
                    $type->reversal() ?? throw DomainError::documentStatus(
                        "Material document {$document} has movement type {$type->value}, which has no reversal.",
                    ),
                    (string) $item['material'], (string) $item['batch'], (string) $item['quantity'],
                );
            }, $this->db->all(
                'SELECT * FROM material_document_item WHERE material_document = ? AND material_document_year = ?
                 ORDER BY CAST(material_document_item AS INTEGER)',
                [$document, $year],
            ));

            if ($lines === []) {
                throw new \LogicException("Material document {$document} has no items.");
            }

            $delivery = $header['delivery_document'];
            $reversal = $this->ledger->post($lines, $delivery, $document, "Reversal of {$document}");

            if ($delivery !== null) {
                $this->db->run("UPDATE delivery SET goods_movement_status = 'A' WHERE delivery_document = ?", [$delivery]);
                $this->db->run("UPDATE billing_document SET is_cancelled = 'X' WHERE delivery_document = ?", [$delivery]);
                $this->orders->refresh((string) $this->db->value(
                    'SELECT sales_order FROM delivery WHERE delivery_document = ?', [$delivery],
                ));
            }

            return $reversal;
        });
    }
}
