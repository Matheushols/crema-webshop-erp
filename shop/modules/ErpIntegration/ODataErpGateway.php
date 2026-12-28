<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use App\Support\Money;
use Crema\ErpIntegration\Contracts\ErpFulfilment;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpRefused;
use Crema\ErpIntegration\Contracts\ErpSalesOrder;
use Crema\ErpIntegration\Contracts\ErpUnavailable;
use Crema\Ordering\Contracts\OrderLineSummary;
use Crema\Ordering\Contracts\OrderSummary;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SensitiveParameter;

/** Speaks OData V2 the way SAP does: CSRF tokens, decimals as strings, answers wrapped in "d". */
final class ODataErpGateway implements ErpGateway
{
    private const int PAGE = 200;

    private ?string $csrfToken = null;

    private string $cookies = '';

    public function __construct(
        private readonly Factory $http,
        private readonly HealthMonitor $health,
        private readonly string $baseUrl,
        private readonly string $user,
        #[SensitiveParameter] private readonly string $password,
        private readonly int $timeoutSeconds,
        private readonly string $soldToParty,
        private readonly string $plant,
        private readonly string $rejectionReason,
    ) {}

    public function findOrdersByReference(string $reference): array
    {
        return $this->salesOrders("PurchaseOrderByCustomer eq {$this->quote($reference)}");
    }

    public function findOrdersInRange(string $firstReference, string $lastReference): array
    {
        return $this->salesOrders(
            "PurchaseOrderByCustomer ge {$this->quote($firstReference)} and PurchaseOrderByCustomer le {$this->quote($lastReference)}",
        );
    }

    public function createSalesOrder(OrderSummary $order): string
    {
        // The order number is all the ERP learns about the customer.
        $created = $this->write('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', [
            'SalesOrderType' => 'OR',
            'SalesOrganization' => 'CR01',
            'DistributionChannel' => '10',
            'OrganizationDivision' => '00',
            'SoldToParty' => $this->soldToParty,
            'PurchaseOrderByCustomer' => $order->number,
            'TransactionCurrency' => 'EUR',
            'to_Item' => array_map(static fn (OrderLineSummary $line): array => [
                'Material' => $line->sku,
                'RequestedQuantity' => (string) $line->quantity,
                'RequestedQuantityUnit' => 'EA',
                'NetPriceAmount' => $line->unitPrice->amount,
            ], $order->lines),
        ])->json('d.SalesOrder');

        return is_string($created) && $created !== ''
            ? $created
            : throw $this->unavailable('The ERP confirmed an order without its number.');
    }

    public function rejectOrder(ErpSalesOrder $order): void
    {
        foreach ($order->activeItems as $item) {
            $this->write(
                'PATCH',
                "API_SALES_ORDER_SRV/A_SalesOrderItem(SalesOrder={$this->quote($order->number)},SalesOrderItem={$this->quote($item)})",
                ['SalesDocumentRjcnReason' => $this->rejectionReason],
            );
        }
    }

    public function fulfilment(ErpSalesOrder $order): ErpFulfilment
    {
        if (! $order->completelyProcessed || ! $order->isActive()) {
            return ErpFulfilment::Open;
        }

        $deliveries = array_unique(array_map($this->text(...), array_column($this->read(
            'API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryItem', "ReferenceSDDocument eq {$this->quote($order->number)}",
        ), 'DeliveryDocument')));

        foreach ($deliveries as $delivery) {
            $bills = $this->read('API_BILLING_DOCUMENT_SRV/A_BillingDocument', "ReferenceSDDocument eq {$this->quote($delivery)}");

            if (! array_any($bills, static fn (array $bill): bool => ($bill['BillingDocumentIsCancelled'] ?? null) === false)) {
                return ErpFulfilment::Shipped;
            }
        }

        return $deliveries === [] ? ErpFulfilment::Open : ErpFulfilment::Billed;
    }

    public function stock(): array
    {
        $stock = [];
        foreach ($this->read('API_MATERIAL_STOCK_SRV/A_MatlStkInAcctMod', "Plant eq {$this->quote($this->plant)} and InventoryStockType eq '01'") as $batch) {
            $material = $this->text($batch['Material'] ?? null);
            // Whole bags only: a fraction of a bag cannot be sold.
            $stock[$material] = ($stock[$material] ?? 0) + (int) $this->text($batch['MatlWrhsStkQtyInMatlBaseUnit'] ?? null);
        }

        return $stock;
    }

    /** @return list<ErpSalesOrder> */
    private function salesOrders(string $filter): array
    {
        return array_map(function (array $order): ErpSalesOrder {
            $items = is_array($order['to_Item'] ?? null) ? ($order['to_Item']['results'] ?? []) : [];
            $active = array_filter(
                is_array($items) ? $items : [],
                static fn (mixed $item): bool => is_array($item) && ($item['SalesDocumentRjcnReason'] ?? '') === '',
            );

            return new ErpSalesOrder(
                $this->text($order['SalesOrder'] ?? null),
                $this->text($order['PurchaseOrderByCustomer'] ?? null),
                array_reduce($active, fn (Money $sum, array $item): Money => $sum->plus(
                    Money::of($this->text($item['NetAmount'] ?? null)),
                ), Money::zero()),
                array_values(array_map(
                    fn (array $item): string => $this->text($item['SalesOrderItem'] ?? null), $active,
                )),
                ($order['OverallSDProcessStatus'] ?? '') === 'C',
            );
        }, $this->read('API_SALES_ORDER_SRV/A_SalesOrder', $filter, 'to_Item'));
    }

    /** @return list<array<mixed>> every page of a collection */
    private function read(string $entity, string $filter, string $expand = ''): array
    {
        $rows = [];

        do {
            $query = array_filter([
                '$filter' => $filter, '$expand' => $expand, '$top' => (string) self::PAGE, '$skip' => (string) count($rows),
            ], static fn (string $value): bool => $value !== '');
            $page = $this->send(fn (PendingRequest $request): Response => $request->get(
                $entity.'?'.http_build_query($query, encoding_type: PHP_QUERY_RFC3986),
            ))->json('d.results');

            if (! is_array($page) || ! array_all($page, static fn (mixed $row): bool => is_array($row))) {
                throw $this->unavailable("The ERP answered {$entity} with something that is not a list.");
            }
            $rows = [...$rows, ...array_values(array_filter($page, is_array(...)))];
        } while (count($page) === self::PAGE);

        return $rows;
    }

    /** @param array<string, mixed> $body */
    private function write(string $method, string $path, array $body): Response
    {
        $attempt = fn (): Response => $this->send(fn (PendingRequest $request): Response => $request
            ->withHeaders(['x-csrf-token' => $this->csrfToken ?? $this->fetchCsrfToken(), 'Cookie' => $this->cookies])
            // On a reused connection that breaks, cURL silently repeats the request, and a repeated
            // POST is a duplicate order. A new connection per write leaves every retry to us.
            ->withOptions(['curl' => [CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true]])
            ->send($method, $path, ['json' => $body]));

        try {
            return $attempt();
        } catch (CsrfTokenExpired) {
            // Nothing was done: the ERP refuses the token before it reads the body.
            $this->csrfToken = null;
        }

        try {
            return $attempt();
        } catch (CsrfTokenExpired) {
            $this->csrfToken = null;

            throw $this->unavailable('The ERP refused a new CSRF token.');
        }
    }

    private function fetchCsrfToken(): string
    {
        $response = $this->send(static fn (PendingRequest $request): Response => $request
            ->withHeaders(['x-csrf-token' => 'Fetch'])->get('API_SALES_ORDER_SRV/A_SalesOrder?%24top=1'));
        $this->cookies = implode('; ', array_map(
            static fn (string $cookie): string => explode(';', $cookie)[0], $response->headers()['Set-Cookie'] ?? [],
        ));

        return $this->csrfToken = $response->header('x-csrf-token') ?: throw $this->unavailable('The ERP sent no CSRF token.');
    }

    /** @param callable(PendingRequest): Response $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call($this->http->baseUrl($this->baseUrl)
                ->withBasicAuth($this->user, $this->password)
                ->acceptJson()
                ->connectTimeout($this->timeoutSeconds)
                ->timeout($this->timeoutSeconds));
        } catch (ConnectionException $error) {
            throw $this->unavailable('No answer from the ERP: '.$error->getMessage());
        }

        if ($response->status() === 403 && strcasecmp($response->header('x-csrf-token'), 'Required') === 0) {
            throw new CsrfTokenExpired;
        }
        // 401 and 403 are our configuration, not this order: keep the order and try again later.
        if ($response->serverError() || in_array($response->status(), [401, 403, 408, 429], true)) {
            throw $this->unavailable("The ERP answered {$response->status()}: {$this->message($response)}");
        }

        $this->health->answered();

        if ($response->failed()) {
            throw new ErpRefused($this->text($response->json('error.code')), $this->message($response));
        }

        return $response;
    }

    private function unavailable(string $message): ErpUnavailable
    {
        $this->health->failed($message);

        return new ErpUnavailable($message);
    }

    private function message(Response $response): string
    {
        return $this->text($response->json('error.message.value')) ?: 'no explanation';
    }

    private function quote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
