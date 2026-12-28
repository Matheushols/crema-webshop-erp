<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

/** The documented subset of SAP services, entity sets and fields. The SAP look lives here. */
final class Catalogue
{
    private const array SERVICES = [
        'API_PRODUCT_SRV' => ['A_Product'],
        'API_BUSINESS_PARTNER' => ['A_BusinessPartner'],
        'API_MATERIAL_STOCK_SRV' => ['A_MatlStkInAcctMod'],
        'API_SALES_ORDER_SRV' => ['A_SalesOrder', 'A_SalesOrderItem'],
        'API_OUTBOUND_DELIVERY_SRV' => ['A_OutbDeliveryHeader', 'A_OutbDeliveryItem'],
        'API_BILLING_DOCUMENT_SRV' => ['A_BillingDocument'],
        'API_MATERIAL_DOCUMENT_SRV' => ['A_MaterialDocumentHeader', 'A_MaterialDocumentItem'],
    ];

    /** @return list<string> */
    public static function services(): array
    {
        return array_keys(self::SERVICES);
    }

    /** @return list<string> */
    public static function entitySets(string $service): array
    {
        return self::SERVICES[$service] ?? [];
    }

    public static function find(string $service, string $entity): EntitySet
    {
        if (! in_array($entity, self::SERVICES[$service] ?? [], true)) {
            throw ODataError::notFound("Unknown entity {$service}/{$entity}.");
        }

        return self::entity($entity);
    }

    public static function entity(string $entity): EntitySet
    {
        $text = static fn (string $sql): array => [$sql, FieldType::Text];
        $decimal = static fn (string $sql): array => [$sql, FieldType::Decimal];
        $date = static fn (string $sql): array => [$sql, FieldType::Date];

        return match ($entity) {
            'A_Product' => new EntitySet($entity, 'product', [
                'Product' => $text('product'),
                'ProductType' => $text('product_type'),
                'BaseUnit' => $text('base_unit'),
                'NetWeight' => $decimal('net_weight_kg'),
                'WeightUnit' => $text("'KG'"),
                'ProductDescription' => $text('description'),
            ], ['Product']),
            'A_BusinessPartner' => new EntitySet($entity, 'business_partner', [
                'BusinessPartner' => $text('business_partner'),
                'BusinessPartnerFullName' => $text('name'),
            ], ['BusinessPartner']),
            'A_MatlStkInAcctMod' => new EntitySet($entity, 'stock JOIN product ON product.product = stock.material', [
                'Material' => $text('material'),
                'Plant' => $text('plant'),
                'StorageLocation' => $text('storage_location'),
                'Batch' => $text('batch'),
                'InventoryStockType' => $text("'01'"),
                'MaterialBaseUnit' => $text('base_unit'),
                'MatlWrhsStkQtyInMatlBaseUnit' => $decimal('quantity'),
            ], ['Material', 'Plant', 'StorageLocation', 'Batch']),
            'A_SalesOrder' => new EntitySet($entity, 'sales_order', [
                'SalesOrder' => $text('sales_order'),
                'SalesOrderType' => $text('sales_order_type'),
                'SalesOrganization' => $text('sales_organization'),
                'DistributionChannel' => $text('distribution_channel'),
                'OrganizationDivision' => $text('organization_division'),
                'SoldToParty' => $text('sold_to_party'),
                'PurchaseOrderByCustomer' => $text('purchase_order_by_customer'),
                'TotalNetAmount' => $decimal('total_net_amount'),
                'TransactionCurrency' => $text('transaction_currency'),
                'OverallSDProcessStatus' => $text('overall_sd_process_status'),
                'CreationDate' => $date('creation_date'),
            ], ['SalesOrder'], ['to_Item' => ['A_SalesOrderItem', ['SalesOrder']]]),
            'A_SalesOrderItem' => new EntitySet($entity, 'sales_order_item', [
                'SalesOrder' => $text('sales_order'),
                'SalesOrderItem' => $text('sales_order_item'),
                'Material' => $text('material'),
                'RequestedQuantity' => $decimal('requested_quantity'),
                'RequestedQuantityUnit' => $text('requested_quantity_unit'),
                'NetPriceAmount' => $decimal('net_price_amount'),
                'NetAmount' => $decimal('net_amount'),
                'SalesDocumentRjcnReason' => $text('rejection_reason'),
            ], ['SalesOrder', 'SalesOrderItem']),
            'A_OutbDeliveryHeader' => new EntitySet($entity, 'delivery', [
                'DeliveryDocument' => $text('delivery_document'),
                'OverallGoodsMovementStatus' => $text('goods_movement_status'),
                'CreationDate' => $date('creation_date'),
            ], ['DeliveryDocument'], ['to_DeliveryDocumentItem' => ['A_OutbDeliveryItem', ['DeliveryDocument']]]),
            'A_OutbDeliveryItem' => new EntitySet($entity, 'delivery_item', [
                'DeliveryDocument' => $text('delivery_document'),
                'DeliveryDocumentItem' => $text('delivery_item'),
                'ReferenceSDDocument' => $text('sales_order'),
                'ReferenceSDDocumentItem' => $text('sales_order_item'),
                'Material' => $text('material'),
                'Batch' => $text('batch'),
                'ActualDeliveryQuantity' => $decimal('quantity'),
                'DeliveryQuantityUnit' => $text('unit'),
            ], ['DeliveryDocument', 'DeliveryDocumentItem']),
            'A_BillingDocument' => new EntitySet($entity, 'billing_document', [
                'BillingDocument' => $text('billing_document'),
                'ReferenceSDDocument' => $text('delivery_document'),
                'TotalNetAmount' => $decimal('total_net_amount'),
                'TransactionCurrency' => $text('transaction_currency'),
                'BillingDocumentIsCancelled' => ['is_cancelled', FieldType::Flag],
                'CreationDate' => $date('creation_date'),
            ], ['BillingDocument']),
            'A_MaterialDocumentHeader' => new EntitySet($entity, 'material_document', [
                'MaterialDocumentYear' => $text('material_document_year'),
                'MaterialDocument' => $text('material_document'),
                'GoodsMovementCode' => $text('goods_movement_code'),
                'PostingDate' => $date('posting_date'),
                'MaterialDocumentHeaderText' => $text('header_text'),
                'DeliveryDocument' => $text('delivery_document'),
            ], ['MaterialDocumentYear', 'MaterialDocument'], [
                'to_MaterialDocumentItem' => ['A_MaterialDocumentItem', ['MaterialDocumentYear', 'MaterialDocument']],
            ]),
            'A_MaterialDocumentItem' => new EntitySet($entity, 'material_document_item', [
                'MaterialDocumentYear' => $text('material_document_year'),
                'MaterialDocument' => $text('material_document'),
                'MaterialDocumentItem' => $text('material_document_item'),
                'GoodsMovementType' => $text('goods_movement_type'),
                'Material' => $text('material'),
                'Plant' => $text('plant'),
                'StorageLocation' => $text('storage_location'),
                'Batch' => $text('batch'),
                'QuantityInEntryUnit' => $decimal('quantity'),
                'EntryUnit' => $text('unit'),
            ], ['MaterialDocumentYear', 'MaterialDocument', 'MaterialDocumentItem']),
            default => throw ODataError::notFound("Unknown entity {$entity}."),
        };
    }
}
