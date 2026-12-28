<?php

declare(strict_types=1);

use Crema\Erp\Domain\DomainError;
use Crema\Erp\FailureModes\FailureInjector;
use Crema\Erp\FailureModes\FailureMode;
use Crema\Erp\OData\Catalogue;
use Crema\Erp\Tests\Erp;

beforeEach(function (): void {
    $this->erp = new Erp;
});

it('E01 refuses a write without a CSRF token', function (): void {
    $response = $this->erp->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', Erp::order(), csrf: false);

    expect($response->getStatusCode())->toBe(403)
        ->and($response->getHeaderLine('x-csrf-token'))->toBe('Required')
        ->and(Erp::json($response)['error']['code'])->toBe('CREMA/003')
        ->and($this->erp->kernel->db->value('SELECT COUNT(*) FROM sales_order'))->toBe('0');
});

it('E01 expires tokens after 30 minutes', function (): void {
    $this->erp->fetchToken();
    $this->erp->clock->advance('+31 minutes');

    expect($this->erp->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', Erp::order())->getStatusCode())->toBe(403);
});

it('E02 creates one order with two items in a deep insert', function (): void {
    $response = $this->erp->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', Erp::order());
    $order = Erp::json($response)['d'];

    expect($response->getStatusCode())->toBe(201)
        ->and($order['SalesOrder'])->toBe('50412')
        ->and($order['TotalNetAmount'])->toBe('43.00')
        ->and($order['OverallSDProcessStatus'])->toBe('A')
        ->and($order['CreationDate'])->toBe('/Date(1804723200000)/')
        ->and(array_column($order['to_Item']['results'], 'SalesOrderItem'))->toBe(['10', '20']);
});

it('E03 accepts the same customer reference twice, as documented', function (): void {
    $first = $this->erp->createOrder();
    $second = $this->erp->createOrder();
    $found = Erp::json($this->erp->request(
        'GET', "API_SALES_ORDER_SRV/A_SalesOrder?\$filter=PurchaseOrderByCustomer eq 'CR-2027-000412'&\$inlinecount=allpages",
    ))['d'];

    expect($second)->not->toBe($first)
        ->and($found['__count'])->toBe('2')
        ->and(array_column($found['results'], 'SalesOrder'))->toBe([$first, $second]);
});

it('E04 roasts 60 kg into 204 bags', function (): void {
    $roast = $this->erp->kernel->roast->handle('GRN-BRA-01', 'ESP-HOUSE-250', '60', '15', '2027-03-09');
    $posted = $this->erp->kernel->db->all(
        "SELECT goods_movement_type, material, quantity FROM material_document_item
         WHERE goods_movement_type IN ('261', '101') ORDER BY material_document",
    );

    expect($roast)->toMatchArray(['batch' => 'B270309A', 'bags' => '204', 'roastedKg' => '51'])
        ->and($posted)->toBe([
            ['goods_movement_type' => '261', 'material' => 'GRN-BRA-01', 'quantity' => '60'],
            ['goods_movement_type' => '101', 'material' => 'ESP-HOUSE-250', 'quantity' => '204'],
        ])
        ->and($this->erp->stock('GRN-BRA-01'))->toBe('540');
});

it('E05 refuses a goods issue larger than the stock and posts nothing', function (): void {
    $order = $this->erp->createOrder();
    $delivery = $this->erp->kernel->createDelivery->handle($order);
    $documents = $this->erp->kernel->db->value('SELECT COUNT(*) FROM material_document');

    $response = $this->erp->request('POST', "API_OUTBOUND_DELIVERY_SRV/PostGoodsIssue?DeliveryDocument='{$delivery}'");

    expect($response->getStatusCode())->toBe(400)
        ->and(Erp::json($response)['error']['code'])->toBe('CREMA/012')
        ->and($this->erp->kernel->db->value('SELECT COUNT(*) FROM material_document'))->toBe($documents)
        ->and($this->erp->stock('FIL-ETHIO-1000'))->toBe('40')
        ->and($this->erp->kernel->db->value('SELECT COUNT(*) FROM billing_document'))->toBe('0');
});

it('E06 takes the oldest batch first across two batches', function (): void {
    $this->erp->kernel->roast->handle('GRN-BRA-01', 'ESP-HOUSE-250', '1', '0', '2027-03-08'); // 4 bags
    $this->erp->kernel->roast->handle('GRN-BRA-01', 'ESP-HOUSE-250', '2', '0', '2027-03-09'); // 8 bags
    $delivery = $this->erp->kernel->createDelivery->handle($this->erp->createOrder(espresso: '6'));
    $this->erp->kernel->postGoodsIssue->handle($delivery);

    $items = Erp::json($this->erp->request(
        'GET', "API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryItem?\$filter=DeliveryDocument eq '{$delivery}' and Material eq 'ESP-HOUSE-250'",
    ))['d']['results'];

    expect($this->erp->stock('ESP-HOUSE-250'))->toBe('0,6')
        ->and(array_map(fn (array $item) => [$item['DeliveryDocumentItem'], $item['Batch'], $item['ActualDeliveryQuantity']], $items))
        ->toBe([['10', 'B270308A', '4'], ['900001', 'B270309A', '2']])
        ->and($this->erp->kernel->db->value('SELECT total_net_amount FROM billing_document'))->toBe('81.00');
});

it('E07 reverses a goods issue with a new document and can issue it again', function (): void {
    $this->erp->kernel->roast->handle('GRN-BRA-01', 'ESP-HOUSE-250', '1', '0', '2027-03-08');
    $this->erp->kernel->roast->handle('GRN-BRA-01', 'ESP-HOUSE-250', '2', '0', '2027-03-09');
    $order = $this->erp->createOrder(espresso: '6');
    $delivery = $this->erp->kernel->createDelivery->handle($order);
    $document = $this->erp->kernel->postGoodsIssue->handle($delivery);

    $response = $this->erp->request('POST', "API_MATERIAL_DOCUMENT_SRV/Cancel?MaterialDocument='{$document}'&MaterialDocumentYear='2027'");
    $reversal = Erp::json($response)['d'];

    expect($response->getStatusCode())->toBe(201)
        ->and($reversal['MaterialDocument'])->not->toBe($document)
        ->and(array_unique(array_column($reversal['to_MaterialDocumentItem']['results'], 'GoodsMovementType')))->toBe(['602'])
        ->and($this->erp->stock('ESP-HOUSE-250'))->toBe('4,8')
        ->and($this->erp->kernel->db->value('SELECT overall_sd_process_status FROM sales_order'))->toBe('B')
        ->and(fn () => $this->erp->kernel->reverse->handle($document, '2027'))->toThrow(DomainError::class);

    $this->erp->kernel->postGoodsIssue->handle($delivery);
    expect($this->erp->stock('ESP-HOUSE-250'))->toBe('0,6')
        ->and($this->erp->kernel->db->value("SELECT COUNT(*) FROM billing_document WHERE is_cancelled = ''"))->toBe('1');
});

it('E08 refuses a filter it does not support', function (string $filter): void {
    $this->erp->createOrder();
    $response = $this->erp->request('GET', 'API_SALES_ORDER_SRV/A_SalesOrder?$filter='.rawurlencode($filter));

    expect($response->getStatusCode())->toBe(400)
        ->and(Erp::json($response)['error']['code'])->toBe('CREMA/001');
})->with([
    'operator' => "SalesOrder ne '1'",
    'or' => "SalesOrder eq '1' or SalesOrder eq '2'",
    'function' => "startswith(SalesOrder,'5')",
    'unknown field' => "Colour eq 'red'",
    'number compared as text' => "TotalNetAmount ge '9'",
    'half a filter' => "SalesOrder eq '1' and",
    'injection' => "SalesOrder eq '1' UNION SELECT 1",
    'empty' => '',
]);

it('E08 refuses an unknown query option', function (): void {
    expect($this->erp->request('GET', 'API_SALES_ORDER_SRV/A_SalesOrder?$orderby=SalesOrder')->getStatusCode())->toBe(400);
});

it('filters by date and range, with quotes inside values', function (): void {
    $this->erp->createOrder("O'Neil-1");
    $this->erp->createOrder('Z-1');
    $find = fn (string $filter): array => array_column(Erp::json($this->erp->request(
        'GET', 'API_SALES_ORDER_SRV/A_SalesOrder?$filter='.rawurlencode($filter),
    ))['d']['results'], 'PurchaseOrderByCustomer');

    expect($find("PurchaseOrderByCustomer eq 'O''Neil-1'"))->toBe(["O'Neil-1"])
        ->and($find("PurchaseOrderByCustomer ge 'P' and PurchaseOrderByCustomer le 'ZZ'"))->toBe(['Z-1'])
        ->and($find("CreationDate ge datetime'2027-03-12T00:00:00'"))->toBe([]);
});

it('E09 saves the order and asks the server to drop the connection', function (): void {
    $this->erp->kernel->failures->set(FailureMode::LostResponse, 'API_SALES_ORDER_SRV', count: 1);
    $first = $this->erp->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', Erp::order());
    $second = $this->erp->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', Erp::order());

    expect($first->getHeaderLine(FailureInjector::DROP_HEADER))->toBe('1')
        ->and($second->hasHeader(FailureInjector::DROP_HEADER))->toBeFalse()
        ->and($this->erp->kernel->db->value('SELECT COUNT(*) FROM sales_order'))->toBe('2')
        ->and($this->erp->kernel->db->value('SELECT status FROM api_log WHERE method = ?', ['POST']))->toBe('201, dropped');
});

it('E10 leaves a rejected item out of the delivery', function (): void {
    $order = $this->erp->createOrder();
    $reject = $this->erp->request(
        'PATCH', "API_SALES_ORDER_SRV/A_SalesOrderItem(SalesOrder='{$order}',SalesOrderItem='10')", ['SalesDocumentRjcnReason' => '61'],
    );
    $delivery = $this->erp->request('POST', 'API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryHeader', [
        'to_DeliveryDocumentItem' => [['ReferenceSDDocument' => $order]],
    ]);

    expect($reject->getStatusCode())->toBe(204)
        ->and(array_column(Erp::json($delivery)['d']['to_DeliveryDocumentItem']['results'], 'Material'))->toBe(['FIL-ETHIO-1000'])
        ->and($this->erp->kernel->db->value('SELECT total_net_amount FROM sales_order'))->toBe('24.00')
        ->and($this->erp->request(
            'PATCH', "API_SALES_ORDER_SRV/A_SalesOrderItem(SalesOrder='{$order}',SalesOrderItem='20')", ['SalesDocumentRjcnReason' => '61'],
        )->getStatusCode())->toBe(400);
});

it('E11 marks every response as simulated', function (): void {
    $responses = [
        $this->erp->request('GET', 'API_PRODUCT_SRV/A_Product'),
        $this->erp->request('GET', 'API_PRODUCT_SRV/A_Nothing'),
        $this->erp->request('GET', 'API_PRODUCT_SRV/A_Product', auth: 'x:y'),
        $this->erp->request('POST', '$batch/$batch'),
        $this->erp->console('GET', '/'),
        $this->erp->console('GET', '/', auth: 'x:y'),
    ];

    expect(array_map(fn ($response) => $response->getStatusCode(), $responses))->toBe([200, 404, 401, 501, 200, 401]);
    foreach ($responses as $response) {
        expect($response->getHeaderLine('X-Simulated-System'))->toBe('crema-erp-simulator');
    }
});

it('E12 keeps the API user and the console user apart', function (): void {
    expect($this->erp->console('GET', '/', auth: 'SHOP_API:api-secret')->getStatusCode())->toBe(401)
        ->and($this->erp->request('GET', 'API_PRODUCT_SRV/A_Product', auth: 'erp-admin:console-secret')->getStatusCode())->toBe(401);
});

it('injects the other failure modes', function (): void {
    $order = fn () => $this->erp->request('POST', 'API_SALES_ORDER_SRV/A_SalesOrder', Erp::order())->getStatusCode();
    $move = fn () => $this->erp->request('POST', 'API_MATERIAL_DOCUMENT_SRV/A_MaterialDocumentHeader', [
        'to_MaterialDocumentItem' => [['GoodsMovementType' => '701', 'Material' => 'FIL-ETHIO-1000', 'Batch' => 'B270301A', 'QuantityInEntryUnit' => '1']],
    ])->getStatusCode();
    $this->erp->fetchToken();

    $this->erp->kernel->failures->set(FailureMode::Unavailable, count: 1);
    expect($order())->toBe(503)->and($order())->toBe(201);

    $this->erp->kernel->failures->set(FailureMode::StockLocked);
    expect($order())->toBe(201)->and($move())->toBe(503);
    $this->erp->clock->advance('+16 minutes'); // a forgotten setting switches itself off
    expect($move())->toBe(201)->and($this->erp->stock('FIL-ETHIO-1000'))->toBe('41');

    $this->erp->kernel->failures->set(FailureMode::CsrfExpired, count: 1);
    expect($order())->toBe(403);
});

it('protects its rules: no negative stock, no delivery movement by hand, no edited document', function (): void {
    $post = fn (string $type, string $quantity) => $this->erp->kernel->postGoodsMovement->handle([
        ['type' => $type, 'material' => 'FIL-ETHIO-1000', 'batch' => 'B270301A', 'quantity' => $quantity],
    ]);

    expect(fn () => $post('702', '41'))->toThrow(DomainError::class, 'Batch B270301A has 40 EA in stock. 41 EA requested.')
        ->and(fn () => $post('601', '1'))->toThrow(DomainError::class)
        ->and(fn () => $post('702', '1.5'))->toThrow(DomainError::class)
        ->and(fn () => $this->erp->kernel->db->run("UPDATE material_document SET header_text = 'x'"))->toThrow(PDOException::class);
});

it('keeps credentials out of the API log', function (): void {
    $this->erp->request('GET', 'API_PRODUCT_SRV/A_Product');
    $log = implode(' ', $this->erp->kernel->db->first('SELECT * FROM api_log'));

    expect($log)->toContain('***')->not->toContain('api-secret')->not->toContain(base64_encode('SHOP_API:api-secret'));
});

it('shows every console page with the simulation banner', function (string $path): void {
    $this->erp->kernel->roast->handle('GRN-BRA-01', 'ESP-HOUSE-250', '60');
    $this->erp->kernel->postGoodsIssue->handle($this->erp->kernel->createDelivery->handle($this->erp->createOrder()));
    $this->erp->kernel->failures->set(FailureMode::Slow, 'API_PRODUCT_SRV');
    $page = $this->erp->console('GET', $path);

    expect($page->getStatusCode())->toBe(200)->and((string) $page->getBody())->toContain('SIMULATED ERP');
})->with(['/', '/stock', '/roasting', '/orders', '/documents', '/log', '/failures', '/reset']);

it('runs the console actions under the same rules', function (): void {
    $go = fn (string $path, array $form): string => urldecode($this->erp->console('POST', $path, $form)->getHeaderLine('Location'));

    expect($go('/roasting', ['green' => 'GRN-BRA-01', 'finished' => 'ESP-HOUSE-250', 'kg' => '60', 'loss' => '15']))->toContain('204 bags')
        ->and($go('/orders', ['reference' => 'PHONE-1', 'material' => 'ESP-HOUSE-250', 'quantity' => '2', 'price' => '9.50']))->toContain('50412')
        ->and($go('/orders/rekey', ['order' => '50412']))->toContain('50413')
        ->and($go('/orders/reject', ['order' => '50413', 'item' => '10']))->toContain('rejected')
        ->and($go('/orders/deliver', ['order' => '50412']))->toContain('80000000')
        ->and($go('/orders/issue', ['delivery' => '80000000']))->toContain('done=')
        ->and($go('/stock/corrections', ['stock' => 'ESP-HOUSE-250|B270311A', 'type' => '702', 'quantity' => '500', 'text' => 'x']))->toContain('refused=')
        ->and($go('/stock/materials', ['product' => 'NEW-1', 'type' => 'FERT', 'weight' => '0.5', 'description' => 'New']))->toContain('created')
        ->and($go('/failures', ['mode' => 'slow', 'service' => '', 'count' => '', 'probability' => '5', 'minutes' => '1', 'delay' => '1']))->toContain('is on')
        ->and($go('/failures/clear', []))->toContain('off')
        ->and($go('/reset', ['confirm' => 'no']))->toContain('refused=')
        ->and($go('/reset', ['confirm' => 'RESET']))->toContain('done=')
        ->and($this->erp->kernel->db->value('SELECT COUNT(*) FROM sales_order'))->toBe('0');
});

it('refuses console forms posted from another site', function (): void {
    expect($this->erp->console('POST', '/reset', ['confirm' => 'RESET'], site: 'cross-site')->getStatusCode())->toBe(403);
});

it('describes for Swagger exactly the entity sets it serves, without credentials', function (): void {
    $response = $this->erp->request('GET', '/docs/openapi.json', auth: 'nobody:nothing');
    $document = Erp::json($response);

    expect($response->getStatusCode())->toBe(200);

    foreach (Catalogue::services() as $service) {
        foreach (Catalogue::entitySets($service) as $entity) {
            $listed = $this->erp->request('GET', "{$service}/{$entity}?\$top=1");

            expect($document['paths'])->toHaveKey("/{$service}/{$entity}")
                ->and($listed->getStatusCode())->toBe(200)
                ->and(array_keys($document['components']['schemas'][$entity]['properties']))
                ->toContain(...array_keys(Catalogue::entity($entity)->fields));
        }
    }
});

it('gives Swagger examples that the API accepts', function (): void {
    $paths = Erp::json($this->erp->request('GET', '/docs/openapi.json'))['paths'];
    $example = static fn (string $path): array => $paths[$path]['post']['requestBody']['content']['application/json']['example'];
    $post = fn (string $path, ?array $body = null): int => $this->erp->request('POST', $path, $body)->getStatusCode();

    expect($post('API_MATERIAL_DOCUMENT_SRV/A_MaterialDocumentHeader', $example('/API_MATERIAL_DOCUMENT_SRV/A_MaterialDocumentHeader')))->toBe(201)
        ->and($post('API_SALES_ORDER_SRV/A_SalesOrder', $example('/API_SALES_ORDER_SRV/A_SalesOrder')))->toBe(201)
        ->and($post('API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryHeader', $example('/API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryHeader')))->toBe(201)
        ->and($post("API_OUTBOUND_DELIVERY_SRV/PostGoodsIssue?DeliveryDocument='80000000'"))->toBe(200);
});
