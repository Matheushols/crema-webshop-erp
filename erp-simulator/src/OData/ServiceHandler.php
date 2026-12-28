<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Crema\Erp\Application\CreateDelivery;
use Crema\Erp\Application\CreateSalesOrder;
use Crema\Erp\Application\PostGoodsIssue;
use Crema\Erp\Application\PostGoodsMovement;
use Crema\Erp\Application\RejectItem;
use Crema\Erp\Application\ReverseMaterialDocument;
use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Response;

/** Translates OData requests into application calls, and back. */
final readonly class ServiceHandler
{
    public function __construct(
        private EntityReader $reader,
        private CreateSalesOrder $createSalesOrder,
        private RejectItem $rejectItem,
        private CreateDelivery $createDelivery,
        private PostGoodsIssue $postGoodsIssue,
        private PostGoodsMovement $postGoodsMovement,
        private ReverseMaterialDocument $reverse,
    ) {}

    /** @param array<string, string> $arguments */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response, array $arguments): ResponseInterface
    {
        $service = $arguments['service'];
        $resource = $arguments['resource'];

        if ($resource === '$batch' || $resource === '$metadata') {
            throw new ODataError(501, 'CREMA/001', "{$resource} is not implemented by this simulator.");
        }
        if (preg_match('/^([A-Za-z_]+)(?:\((.+)\))?$/', $resource, $parts) !== 1) {
            throw ODataError::notFound("Unknown resource {$resource}.");
        }

        try {
            return match ($request->getMethod().' '."{$service}/{$parts[1]}") {
                'POST API_SALES_ORDER_SRV/A_SalesOrder' => $this->salesOrder(Payload::from($request)),
                'PATCH API_SALES_ORDER_SRV/A_SalesOrderItem',
                'MERGE API_SALES_ORDER_SRV/A_SalesOrderItem' => $this->rejection($parts[2] ?? '', Payload::from($request)),
                'POST API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryHeader' => $this->delivery(Payload::from($request)),
                'POST API_OUTBOUND_DELIVERY_SRV/PostGoodsIssue' => $this->goodsIssue($request),
                'POST API_MATERIAL_DOCUMENT_SRV/A_MaterialDocumentHeader' => $this->movement(Payload::from($request)),
                'POST API_MATERIAL_DOCUMENT_SRV/Cancel' => $this->cancel($request),
                default => $this->read($request, $service, $parts[1], $parts[2] ?? null),
            };
        } catch (DomainError $error) {
            throw ODataError::fromDomain($error);
        }
    }

    private function read(ServerRequestInterface $request, string $service, string $entity, ?string $key): ResponseInterface
    {
        $set = Catalogue::find($service, $entity);

        if ($request->getMethod() !== 'GET') {
            throw new ODataError(405, 'CREMA/001', "{$request->getMethod()} is not supported on {$entity}.");
        }

        return Json::data($key === null
            ? $this->reader->collection($set, $request->getQueryParams())
            : $this->reader->single($set, $this->key($set, $key), $request->getQueryParams()));
    }

    private function salesOrder(Payload $body): ResponseInterface
    {
        $body->allow([
            'SalesOrderType', 'SalesOrganization', 'DistributionChannel', 'OrganizationDivision',
            'SoldToParty', 'PurchaseOrderByCustomer', 'TransactionCurrency', 'to_Item',
        ])->expect('SalesOrderType', 'OR')->expect('SalesOrganization', 'CR01')
            ->expect('DistributionChannel', '10')->expect('OrganizationDivision', '00');

        $order = $this->createSalesOrder->handle(
            $body->text('SoldToParty'),
            $body->text('PurchaseOrderByCustomer'),
            $body->text('TransactionCurrency'),
            array_map(static fn (Payload $item): array => [
                'material' => $item->allow(['Material', 'RequestedQuantity', 'RequestedQuantityUnit', 'NetPriceAmount'])
                    ->expect('RequestedQuantityUnit', 'EA')->text('Material'),
                'quantity' => $item->text('RequestedQuantity'),
                'price' => Decimal::parse($item->text('NetPriceAmount'), 'NetPriceAmount'),
            ], $body->children('to_Item')),
        );

        return $this->created('A_SalesOrder', ['SalesOrder' => $order], 'to_Item');
    }

    private function rejection(string $key, Payload $body): ResponseInterface
    {
        $fields = $this->key(Catalogue::entity('A_SalesOrderItem'), $key);
        $this->rejectItem->handle(
            $fields['SalesOrder'], $fields['SalesOrderItem'],
            $body->allow(['SalesDocumentRjcnReason'])->text('SalesDocumentRjcnReason'),
        );

        return new Response(204);
    }

    private function delivery(Payload $body): ResponseInterface
    {
        $items = $body->allow(['to_DeliveryDocumentItem'])->children('to_DeliveryDocumentItem');
        $orders = array_unique(array_map(static fn (Payload $item): string => $item
            ->allow(['ReferenceSDDocument', 'ReferenceSDDocumentItem'])->text('ReferenceSDDocument'), $items));

        if (count($orders) !== 1) {
            throw ODataError::malformed('A delivery has exactly one reference order.');
        }

        $numbers = array_map(static fn (Payload $item): string => $item->text('ReferenceSDDocumentItem', ''), $items);
        $delivery = $this->createDelivery->handle(
            array_values($orders)[0], $numbers === [''] ? null : $numbers,
        );

        return $this->created('A_OutbDeliveryHeader', ['DeliveryDocument' => $delivery], 'to_DeliveryDocumentItem');
    }

    private function goodsIssue(ServerRequestInterface $request): ResponseInterface
    {
        $delivery = $this->argument($request, 'DeliveryDocument');
        $this->postGoodsIssue->handle($delivery);

        return Json::data($this->reader->single(Catalogue::entity('A_OutbDeliveryHeader'), ['DeliveryDocument' => $delivery]));
    }

    private function movement(Payload $body): ResponseInterface
    {
        $body->allow(['GoodsMovementCode', 'PostingDate', 'DocumentDate', 'MaterialDocumentHeaderText', 'to_MaterialDocumentItem']);
        $posted = $this->postGoodsMovement->handle(array_map(static fn (Payload $item): array => [
            'type' => $item->allow([
                'Material', 'Plant', 'StorageLocation', 'Batch', 'GoodsMovementType', 'QuantityInEntryUnit', 'EntryUnit',
            ])->expect('Plant', 'RO01')->text('GoodsMovementType'),
            'material' => $item->text('Material'),
            'batch' => $item->text('Batch'),
            'quantity' => $item->text('QuantityInEntryUnit'),
        ], $body->children('to_MaterialDocumentItem')), $body->text('MaterialDocumentHeaderText', ''));

        return $this->materialDocument($posted);
    }

    private function cancel(ServerRequestInterface $request): ResponseInterface
    {
        return $this->materialDocument($this->reverse->handle(
            $this->argument($request, 'MaterialDocument'), $this->argument($request, 'MaterialDocumentYear'),
        ));
    }

    /** @param array{document: string, year: string} $posted */
    private function materialDocument(array $posted): ResponseInterface
    {
        return $this->created('A_MaterialDocumentHeader', [
            'MaterialDocumentYear' => $posted['year'], 'MaterialDocument' => $posted['document'],
        ], 'to_MaterialDocumentItem');
    }

    /** @param array<string, string> $key */
    private function created(string $entity, array $key, string $expand): ResponseInterface
    {
        return Json::data($this->reader->single(Catalogue::entity($entity), $key, ['$expand' => $expand]), 201);
    }

    /** A function import argument: ?DeliveryDocument='80000000' */
    private function argument(ServerRequestInterface $request, string $name): string
    {
        $value = $request->getQueryParams()[$name] ?? null;

        if (! is_string($value) || preg_match("/^'([^']+)'$/", $value, $match) !== 1) {
            throw ODataError::malformed("{$name} is required, in single quotes.");
        }

        return $match[1];
    }

    /** @return array<string, string> ('50412') or (SalesOrder='50412',SalesOrderItem='10') */
    private function key(EntitySet $set, string $text): array
    {
        if (count($set->keys) === 1 && preg_match("/^'([^']+)'$/", $text, $match) === 1) {
            return [$set->keys[0] => $match[1]];
        }

        $key = [];
        foreach (explode(',', $text) as $part) {
            if (preg_match("/^([A-Za-z]+)='([^']+)'$/", trim($part), $match) !== 1) {
                throw ODataError::malformed("Malformed key ({$text}).");
            }
            $key[$match[1]] = $match[2];
        }

        if (array_diff($set->keys, array_keys($key)) !== [] || count($key) !== count($set->keys)) {
            throw ODataError::malformed('The key needs: '.implode(', ', $set->keys));
        }

        return $key;
    }
}
