<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\MovementLine;
use Crema\Erp\Domain\MovementType;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\MasterData;
use Crema\Erp\Persistence\StockLedger;

/** Goes back to the seed data. Exists only because this is a simulator. */
final readonly class ResetData
{
    private const array TABLES = [
        'api_log', 'failure_mode', 'csrf_session', 'billing_document', 'delivery_item', 'delivery',
        'material_document_item', 'material_document', 'sales_order_item', 'sales_order', 'stock',
        'product', 'business_partner', 'number_range',
    ];

    public function __construct(private Database $db, private MasterData $masterData, private StockLedger $ledger) {}

    public function seedIfEmpty(): bool
    {
        return $this->db->transaction(function (): bool {
            if ($this->db->value('SELECT COUNT(*) FROM product') !== '0') {
                return false;
            }
            $this->seed();

            return true;
        });
    }

    public function handle(): void
    {
        $this->db->transaction(function (): void {
            foreach (self::TABLES as $table) {
                $this->db->run("DELETE FROM {$table}");
            }
            $this->seed();
        });
    }

    private function seed(): void
    {
        /** @var array{partners: array<int, string>, products: list<array{string, string, string, string, string}>, opening_stock: list<array{string, string, string}>} $data */
        $data = require dirname(__DIR__, 2).'/seed/data.php';

        foreach ($data['partners'] as $number => $name) {
            $this->db->insert('business_partner', ['business_partner' => (string) $number, 'name' => $name]);
        }
        foreach ($data['products'] as $product) {
            $this->masterData->createProduct(...$product);
        }
        foreach ($data['opening_stock'] as [$material, $batch, $quantity]) {
            $this->ledger->post(
                [new MovementLine(MovementType::InitialStock, $material, $batch, $quantity)],
                text: 'Opening stock',
            );
        }
    }
}
