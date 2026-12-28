<?php

declare(strict_types=1);

namespace Crema\Erp\Console;

use Crema\Erp\Application\CreateSalesOrder;
use Crema\Erp\BasicAuth;
use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\MovementType;
use Crema\Erp\FailureModes\FailureMode;
use Crema\Erp\Kernel;
use Crema\Erp\OData\Catalogue;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Psr7\Response;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

/** The ERP team's screens. Every action posts the same documents, under the same rules, as the API. */
final readonly class Console
{
    private Environment $twig;

    public function __construct(private Kernel $erp)
    {
        $this->twig = new Environment(new FilesystemLoader(__DIR__.'/templates'), [
            'strict_variables' => true,
            'cache' => sys_get_temp_dir().'/crema-erp-twig',
            'auto_reload' => true,
        ]);
        $this->twig->addFilter(new TwigFilter(
            'movement', static fn (string $type): string => MovementType::from($type)->label(),
        ));
    }

    /** @return App<ContainerInterface|null> */
    public static function create(Kernel $kernel, BasicAuth $auth): App
    {
        $app = AppFactory::create();
        $console = new self($kernel);

        $app->get('/', $console->page('dashboard', $console->dashboard(...)));
        $app->get('/stock', $console->page('stock', $console->stock(...)));
        $app->get('/roasting', $console->page('roasting', $console->roasting(...)));
        $app->get('/orders', $console->page('orders', $console->orders(...)));
        $app->get('/documents', $console->page('documents', $console->documents(...)));
        $app->get('/log', $console->page('log', $console->log(...)));
        $app->get('/failures', $console->page('failures', $console->failures(...)));
        $app->get('/reset', $console->page('reset', static fn (): array => []));

        $app->post('/stock/materials', $console->action('/stock', $console->createMaterial(...)));
        $app->post('/stock/corrections', $console->action('/stock', $console->correctStock(...)));
        $app->post('/roasting', $console->action('/roasting', $console->roast(...)));
        $app->post('/orders', $console->action('/orders', $console->keyIn(...)));
        $app->post('/orders/rekey', $console->action('/orders', $console->rekey(...)));
        $app->post('/orders/deliver', $console->action('/orders', $console->deliver(...)));
        $app->post('/orders/issue', $console->action('/orders', $console->issue(...)));
        $app->post('/orders/reject', $console->action('/orders', $console->reject(...)));
        $app->post('/documents/reverse', $console->action('/documents', $console->reverse(...)));
        $app->post('/failures', $console->action('/failures', $console->setFailure(...)));
        $app->post('/failures/clear', $console->action('/failures', $console->clearFailures(...)));
        $app->post('/reset', $console->action('/', $console->reset(...)));

        $app->addErrorMiddleware(false, true, true);
        $app->add(static function (ServerRequestInterface $request, RequestHandlerInterface $handler) use ($auth): ResponseInterface {
            $response = match (true) {
                ! $auth->accepts($request) => (new Response(401))->withHeader('WWW-Authenticate', 'Basic realm="Simulated ERP console"'),
                $request->getMethod() === 'POST' && ! self::sameOrigin($request) => new Response(403),
                default => $handler->handle($request),
            };

            return $response
                ->withHeader('X-Simulated-System', 'crema-erp-simulator')
                ->withHeader('X-Frame-Options', 'DENY')
                ->withHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'");
        });

        return $app;
    }

    /** Browsers resend Basic credentials from any site, so a form must come from this console. */
    private static function sameOrigin(ServerRequestInterface $request): bool
    {
        $site = $request->getHeaderLine('Sec-Fetch-Site');
        $origin = $request->getHeaderLine('Origin');

        return match (true) {
            $site !== '' => in_array($site, ['same-origin', 'none'], true),
            $origin !== '' => preg_replace('#^https?://#', '', $origin) === $request->getHeaderLine('Host'),
            default => true,
        };
    }

    /**
     * @param  callable(): array<string, mixed>  $data
     * @return \Closure(ServerRequestInterface, ResponseInterface): ResponseInterface
     */
    private function page(string $name, callable $data): \Closure
    {
        return function (ServerRequestInterface $request, ResponseInterface $response) use ($name, $data): ResponseInterface {
            $query = $request->getQueryParams();
            $response->getBody()->write($this->twig->render("{$name}.twig", [
                ...$data(),
                'page' => $name,
                'done' => $query['done'] ?? null,
                'refused' => $query['refused'] ?? null,
                'active_failures' => $this->erp->failures->active(),
            ]));

            return $response;
        };
    }

    /**
     * @param  callable(array<string, string>): string  $action  returns the message to show
     * @return \Closure(ServerRequestInterface): ResponseInterface
     */
    private function action(string $back, callable $action): \Closure
    {
        return static function (ServerRequestInterface $request) use ($back, $action): ResponseInterface {
            $form = array_map(
                static fn (mixed $value): string => is_string($value) ? trim($value) : '',
                (array) $request->getParsedBody(),
            );

            try {
                $result = ['done' => $action($form)];
            } catch (DomainError $error) {
                $result = ['refused' => $error->getMessage()];
            }

            return (new Response(303))->withHeader('Location', $back.'?'.http_build_query($result));
        };
    }

    /** @return array<string, mixed> */
    private function dashboard(): array
    {
        $db = $this->erp->db;

        return [
            'open_orders' => $db->value("SELECT COUNT(*) FROM sales_order WHERE overall_sd_process_status <> 'C'"),
            'orders' => $db->value('SELECT COUNT(*) FROM sales_order'),
            'deliveries' => $db->value('SELECT COUNT(*) FROM delivery'),
            'billed' => array_reduce(
                $db->all("SELECT total_net_amount FROM billing_document WHERE is_cancelled = ''"),
                static fn (string $sum, array $row): string => Decimal::money(Decimal::add($sum, (string) $row['total_net_amount'])),
                '0.00',
            ),
            'stock' => $this->totals(),
            'calls' => $db->all('SELECT * FROM api_log ORDER BY id DESC LIMIT 10'),
        ];
    }

    /** @return array<string, mixed> */
    private function stock(): array
    {
        return [
            'products' => $this->totals(),
            'batches' => $this->erp->db->all('SELECT * FROM stock ORDER BY material, id'),
        ];
    }

    /** @return list<array<string, string|null>> */
    private function totals(): array
    {
        return array_map(fn (array $product): array => [
            ...$product,
            'quantity' => Decimal::quantity(array_reduce(
                $this->erp->ledger->batches((string) $product['product']),
                static fn (string $sum, array $batch): string => Decimal::add($sum, $batch['quantity']), '0',
            )),
        ], $this->erp->db->all('SELECT * FROM product ORDER BY product_type DESC, product'));
    }

    /** @return array<string, mixed> */
    private function roasting(): array
    {
        return [
            'products' => $this->totals(),
            'roasts' => $this->erp->db->all(
                "SELECT d.*, i.goods_movement_type, i.material, i.batch, i.quantity, i.unit
                 FROM material_document d JOIN material_document_item i USING (material_document, material_document_year)
                 WHERE i.goods_movement_type IN ('261', '101') ORDER BY CAST(d.material_document AS INTEGER) DESC LIMIT 20",
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function orders(): array
    {
        $db = $this->erp->db;

        return [
            'orders' => array_map(static fn (array $order): array => [
                ...$order,
                'items' => $db->all(
                    'SELECT * FROM sales_order_item WHERE sales_order = ? ORDER BY CAST(sales_order_item AS INTEGER)',
                    [$order['sales_order']],
                ),
                'deliveries' => $db->all('SELECT * FROM delivery WHERE sales_order = ?', [$order['sales_order']]),
            ], $db->all('SELECT * FROM sales_order ORDER BY CAST(sales_order AS INTEGER) DESC LIMIT 50')),
            'for_sale' => $db->all("SELECT * FROM product WHERE product_type = 'FERT' ORDER BY product"),
        ];
    }

    /** @return array<string, mixed> */
    private function documents(): array
    {
        $db = $this->erp->db;

        return [
            'deliveries' => $db->all('SELECT * FROM delivery ORDER BY delivery_document DESC LIMIT 50'),
            'billing' => $db->all(
                'SELECT b.*, d.sales_order FROM billing_document b JOIN delivery d USING (delivery_document)
                 ORDER BY billing_document DESC LIMIT 50',
            ),
            'movements' => $db->all(
                'SELECT d.*, i.goods_movement_type, i.material, i.batch, i.quantity, i.unit, i.material_document_item,
                        (SELECT r.material_document FROM material_document r WHERE r.reversed_document = d.material_document) AS reversed_by
                 FROM material_document d JOIN material_document_item i USING (material_document, material_document_year)
                 ORDER BY CAST(d.material_document AS INTEGER) DESC, CAST(i.material_document_item AS INTEGER) LIMIT 100',
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function log(): array
    {
        return ['calls' => $this->erp->db->all('SELECT * FROM api_log ORDER BY id DESC LIMIT 100')];
    }

    /** @return array<string, mixed> */
    private function failures(): array
    {
        return ['modes' => FailureMode::cases(), 'services' => Catalogue::services()];
    }

    /** @param array<string, string> $form */
    private function createMaterial(array $form): string
    {
        $number = $form['product'] ?? '';
        $this->erp->masterData->createProduct(
            $number, $form['type'] ?? '', ($form['type'] ?? '') === 'ROH' ? 'KG' : 'EA',
            Decimal::positive($form['weight'] ?? '', 'Weight'), $form['description'] ?? '',
        );

        return "Material {$number} created.";
    }

    /** @param array<string, string> $form */
    private function correctStock(array $form): string
    {
        [$material, $batch] = [...explode('|', $form['stock'] ?? '', 2), ''];

        if (! in_array($form['type'] ?? '', ['701', '702'], true)) {
            throw DomainError::invalid('A correction is posted as 701 or 702.');
        }

        $posted = $this->erp->postGoodsMovement->handle([[
            'type' => $form['type'], 'material' => $material, 'batch' => $batch, 'quantity' => $form['quantity'] ?? '',
        ]], $form['text'] ?? '');

        return "Posted as material document {$posted['document']}.";
    }

    /** @param array<string, string> $form */
    private function roast(array $form): string
    {
        $result = $this->erp->roast->handle(
            $form['green'] ?? '', $form['finished'] ?? '', $form['kg'] ?? '', $form['loss'] ?? '',
        );

        return "Roasted. {$result['bags']} bags received in batch {$result['batch']}.";
    }

    /** @param array<string, string> $form */
    private function keyIn(array $form): string
    {
        $order = $this->erp->createSalesOrder->handle(
            CreateSalesOrder::WEBSHOP_PARTNER, $form['reference'] ?? '', 'EUR', [[
                'material' => $form['material'] ?? '',
                'quantity' => $form['quantity'] ?? '',
                'price' => Decimal::parse($form['price'] ?? '', 'The price'),
            ]],
        );

        return "Sales order {$order} created.";
    }

    /** @param array<string, string> $form */
    private function rekey(array $form): string
    {
        return 'Sales order '.$this->erp->createSalesOrder->rekey($form['order'] ?? '').' created, with the same customer reference.';
    }

    /** @param array<string, string> $form */
    private function deliver(array $form): string
    {
        return 'Delivery '.$this->erp->createDelivery->handle($form['order'] ?? '').' created. Post its goods issue to ship it.';
    }

    /** @param array<string, string> $form */
    private function issue(array $form): string
    {
        return 'Goods issue posted as material document '.$this->erp->postGoodsIssue->handle($form['delivery'] ?? '').'.';
    }

    /** @param array<string, string> $form */
    private function reject(array $form): string
    {
        [$order, $item] = [$form['order'] ?? '', $form['item'] ?? ''];
        $this->erp->rejectItem->handle($order, $item, '61');

        return "Item {$item} of sales order {$order} rejected.";
    }

    /** @param array<string, string> $form */
    private function reverse(array $form): string
    {
        $reversal = $this->erp->reverse->handle($form['document'] ?? '', $form['year'] ?? '');

        return "Reversed by material document {$reversal['document']}.";
    }

    /** @param array<string, string> $form */
    private function setFailure(array $form): string
    {
        $mode = FailureMode::tryFrom($form['mode'] ?? '') ?? throw DomainError::invalid('Choose a failure mode.');
        $number = static fn (string $field): int => (int) (ctype_digit($form[$field] ?? '')
            ? $form[$field] : throw DomainError::invalid("{$field} must be a whole number."));

        $this->erp->failures->set(
            $mode, $form['service'] ?? '', ($form['count'] ?? '') === '' ? null : $number('count'),
            $number('probability'), $number('minutes'), $number('delay'),
        );

        return "Failure mode {$mode->value} is on.";
    }

    private function clearFailures(): string
    {
        $this->erp->failures->clear();

        return 'All failure modes are off.';
    }

    /** @param array<string, string> $form */
    private function reset(array $form): string
    {
        if (($form['confirm'] ?? '') !== 'RESET') {
            throw DomainError::invalid('Type RESET to confirm.');
        }
        $this->erp->reset->handle();

        return 'Back to the seed data.';
    }
}
