<?php

declare(strict_types=1);

namespace Crema\Erp\Persistence;

use Crema\Erp\Domain\DomainError;

final readonly class MasterData
{
    public const string PLANT = 'RO01';

    public function __construct(private Database $db) {}

    /** @return array{product: string, product_type: string, base_unit: string, net_weight_kg: string, description: string} */
    public function product(string $product): array
    {
        $row = $this->db->first('SELECT * FROM product WHERE product = ?', [$product])
            ?? throw DomainError::unknownMasterData("Material {$product} does not exist.");

        return [
            'product' => (string) $row['product'],
            'product_type' => (string) $row['product_type'],
            'base_unit' => (string) $row['base_unit'],
            'net_weight_kg' => (string) $row['net_weight_kg'],
            'description' => (string) $row['description'],
        ];
    }

    public function requirePartner(string $partner): void
    {
        $this->db->first('SELECT 1 FROM business_partner WHERE business_partner = ?', [$partner])
            ?? throw DomainError::unknownMasterData("Business partner {$partner} does not exist.");
    }

    /** Green coffee and finished goods are stored apart. */
    public static function storageLocation(string $productType): string
    {
        return $productType === 'ROH' ? 'GR01' : 'FG01';
    }

    public function createProduct(string $product, string $type, string $unit, string $netWeightKg, string $description): void
    {
        if (preg_match('/^[A-Z0-9-]{3,40}$/', $product) !== 1) {
            throw DomainError::invalid('A material number has 3 to 40 capital letters, digits or hyphens.');
        }
        if (! in_array($type, ['ROH', 'FERT'], true) || ! in_array($unit, ['KG', 'EA'], true) || trim($description) === '') {
            throw DomainError::invalid('A material needs a type (ROH, FERT), a unit (KG, EA) and a description.');
        }
        if ($this->db->first('SELECT 1 FROM product WHERE product = ?', [$product]) !== null) {
            throw DomainError::invalid("Material {$product} already exists.");
        }

        $this->db->insert('product', [
            'product' => $product, 'product_type' => $type, 'base_unit' => $unit,
            'net_weight_kg' => $netWeightKg, 'description' => trim($description),
        ]);
    }
}
