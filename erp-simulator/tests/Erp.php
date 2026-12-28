<?php

declare(strict_types=1);

namespace Crema\Erp\Tests;

use Crema\Erp\BasicAuth;
use Crema\Erp\Console\Console;
use Crema\Erp\Kernel;
use Crema\Erp\OData\Api;
use Crema\Erp\OData\CsrfGuard;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/** A whole simulator in memory, called through its HTTP applications. */
final class Erp
{
    public const string BASE = 'http://erp:8080/sap/opu/odata/sap/';

    public Kernel $kernel;

    private string $token = '';

    private string $session = '';

    public function __construct(public FixedClock $clock = new FixedClock)
    {
        $this->kernel = new Kernel(':memory:', $this->clock);
        $this->kernel->reset->seedIfEmpty();
    }

    /** @param array<mixed>|null $body */
    public function request(string $method, string $path, ?array $body = null, bool $csrf = true, string $auth = 'SHOP_API:api-secret'): ResponseInterface
    {
        $uri = str_starts_with($path, '/') ? 'http://erp:8080'.$path : self::BASE.str_replace(' ', '%20', $path);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = (new ServerRequestFactory)->createServerRequest($method, $uri)
            ->withQueryParams($query)
            ->withHeader('Authorization', 'Basic '.base64_encode($auth));

        if ($body !== null) {
            $request->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));
        }
        if ($csrf && $method !== 'GET') {
            $this->token !== '' || $this->fetchToken();
            $request = $request->withHeader('x-csrf-token', $this->token)->withCookieParams([CsrfGuard::COOKIE => $this->session]);
        }
        if ($csrf && $method === 'GET' && $this->token === '') {
            $request = $request->withHeader('x-csrf-token', 'Fetch');
        }

        return Api::create($this->kernel, new BasicAuth('SHOP_API', 'api-secret'))->handle($request);
    }

    public function fetchToken(): void
    {
        $response = $this->request('GET', 'API_SALES_ORDER_SRV/A_SalesOrder?$top=1');
        $this->token = $response->getHeaderLine('x-csrf-token');
        preg_match('/=([0-9a-f]+);/', $response->getHeaderLine('Set-Cookie'), $cookie);
        $this->session = $cookie[1] ?? '';
    }

    /** @param array<string, string> $form */
    public function console(string $method, string $path, array $form = [], string $auth = 'erp-admin:console-secret', string $site = 'same-origin'): ResponseInterface
    {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);

        return Console::create($this->kernel, new BasicAuth('erp-admin', 'console-secret'))->handle(
            (new ServerRequestFactory)->createServerRequest($method, "http://localhost:8091{$path}")
                ->withQueryParams($query)
                ->withParsedBody($form)
                ->withHeader('Sec-Fetch-Site', $site)
                ->withHeader('Authorization', 'Basic '.base64_encode($auth)),
        );
    }

    /** @return array<string, mixed> */
    public static function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> the payload in the README */
    public static function order(string $reference = 'CR-2027-000412', string $espresso = '2'): array
    {
        return [
            'SalesOrderType' => 'OR', 'SalesOrganization' => 'CR01', 'DistributionChannel' => '10', 'OrganizationDivision' => '00',
            'SoldToParty' => '10100001', 'PurchaseOrderByCustomer' => $reference, 'TransactionCurrency' => 'EUR',
            'to_Item' => [
                ['Material' => 'ESP-HOUSE-250', 'RequestedQuantity' => $espresso, 'RequestedQuantityUnit' => 'EA', 'NetPriceAmount' => '9.50'],
                ['Material' => 'FIL-ETHIO-1000', 'RequestedQuantity' => '1', 'RequestedQuantityUnit' => 'EA', 'NetPriceAmount' => '24.00'],
            ],
        ];
    }

    public function createOrder(string $reference = 'CR-2027-000412', string $espresso = '2'): string
    {
        return self::json($this->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', self::order($reference, $espresso)))['d']['SalesOrder'];
    }

    public function stock(string $material): string
    {
        return implode(',', array_column($this->kernel->ledger->batches($material), 'quantity'));
    }
}
