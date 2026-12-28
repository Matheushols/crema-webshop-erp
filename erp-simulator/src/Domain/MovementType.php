<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

enum MovementType: string
{
    case GoodsReceipt = '101';
    case GoodsReceiptReversal = '102';
    case IssueToProduction = '261';
    case IssueToProductionReversal = '262';
    case InitialStock = '561';
    case InitialStockReversal = '562';
    case IssueForDelivery = '601';
    case IssueForDeliveryReversal = '602';
    case InventoryGain = '701';
    case InventoryLoss = '702';

    public function addsStock(): bool
    {
        return match ($this) {
            self::GoodsReceipt, self::IssueToProductionReversal, self::InitialStock,
            self::IssueForDeliveryReversal, self::InventoryGain => true,
            default => false,
        };
    }

    /** SAP convention: movement type plus one. Inventory differences have no reversal. */
    public function reversal(): ?self
    {
        return match ($this) {
            self::GoodsReceipt => self::GoodsReceiptReversal,
            self::IssueToProduction => self::IssueToProductionReversal,
            self::InitialStock => self::InitialStockReversal,
            self::IssueForDelivery => self::IssueForDeliveryReversal,
            default => null,
        };
    }

    /** The transaction group a material document belongs to in SAP. */
    public function goodsMovementCode(): string
    {
        return match ($this) {
            self::GoodsReceipt, self::GoodsReceiptReversal => '02',
            self::InitialStock, self::InitialStockReversal => '05',
            default => '03',
        };
    }

    /** Delivery movements exist only as a consequence of a delivery. */
    public function belongsToDelivery(): bool
    {
        return $this === self::IssueForDelivery || $this === self::IssueForDeliveryReversal;
    }

    public function label(): string
    {
        return match ($this) {
            self::GoodsReceipt => 'Goods receipt',
            self::GoodsReceiptReversal => 'Goods receipt reversal',
            self::IssueToProduction => 'Issue to production',
            self::IssueToProductionReversal => 'Issue to production reversal',
            self::InitialStock => 'Initial entry of stock',
            self::InitialStockReversal => 'Initial entry reversal',
            self::IssueForDelivery => 'Goods issue for delivery',
            self::IssueForDeliveryReversal => 'Goods issue reversal',
            self::InventoryGain => 'Inventory difference: gain',
            self::InventoryLoss => 'Inventory difference: loss',
        };
    }
}
