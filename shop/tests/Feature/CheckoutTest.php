<?php

declare(strict_types=1);

use App\Auth\Role;
use Crema\Catalog\Contracts\Availability;
use Crema\Ordering\Contracts\Orders;
use Crema\Ordering\Contracts\OrderStatus;
use Crema\Ordering\Contracts\OutOfStock;
use Crema\Ordering\ExpireReservations;
use Crema\Payments\DeliverPaymentEvent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * @param  array<string, string>  $change
 * @return array<string, string>
 */
function checkoutForm(array $change = []): array
{
    return [
        'name' => 'Ada', 'email' => 'ada@example.com', 'country' => 'NL', 'street' => 'Keizersgracht',
        'house_number' => '12A', 'box' => '3', 'postcode' => '1012ab', 'city' => 'Amsterdam', ...$change,
    ];
}

beforeEach(function (): void {
    $this->erp = fakeErp();
});

function available(string $sku): int
{
    return app(Availability::class)->of([$sku])[$sku];
}

it('shows products, prices and availability without calling the ERP', function (): void {
    Http::preventStrayRequests();
    setStock('FIL-ETHIO-1000', 0);

    $this->get('/')->assertOk()->assertSee('House Espresso')->assertSee('€9.50')->assertSee('Sold out');
    $this->get('/products/ESP-HOUSE-250')->assertOk()->assertSee('hazelnut');
    $this->get('/products/NOTHING')->assertNotFound();
});

it('takes a customer from the shelf to a paid order', function (): void {
    Bus::fake();
    $this->post('/cart', ['sku' => 'ESP-HOUSE-250', 'quantity' => 2])->assertRedirect('/cart');
    $this->post('/cart', ['sku' => 'FIL-ETHIO-1000', 'quantity' => 1]);
    $this->get('/cart')->assertSee('€43.00');
    $this->get('/checkout')->assertSee('€47.95');

    $response = $this->post('/checkout', checkoutForm());
    $response->assertRedirect('/orders/CR-2027-000412');
    $cookie = $response->getCookie('crema_customer')->getValue();

    $this->withCookie('crema_customer', $cookie)->get('/orders/CR-2027-000412')->assertOk()->assertSee('Pay €47.95')->assertSee('Keizersgracht 12A, box 3')->assertSee('1012 AB Amsterdam');
    $this->withCookie('crema_customer', $cookie)->post('/orders/CR-2027-000412/pay')->assertRedirect();
    Bus::assertDispatched(DeliverPaymentEvent::class, fn ($job) => $job->amount === '47.95');
    $this->get('/cart')->assertSee('Your cart is empty');
});

it('refuses an address a parcel cannot reach', function (array $change, string $field): void {
    $this->post('/cart', ['sku' => 'ESP-HOUSE-250', 'quantity' => 1]);

    $this->post('/checkout', checkoutForm($change))->assertSessionHasErrors($field);
    expect(DB::table('orders')->count())->toBe(0);
})->with([
    'no street' => [['street' => ''], 'street'],
    'number as street' => [['street' => '12'], 'street'],
    'number twice' => [['street' => 'Keizersgracht 12A'], 'street'],
    'no house number' => [['house_number' => ''], 'house_number'],
    'words as house number' => [['house_number' => 'near the church'], 'house_number'],
    'postcode of another country' => [['country' => 'BE'], 'postcode'],
    'half a postcode' => [['postcode' => '1012'], 'postcode'],
    'number as city' => [['city' => '1012'], 'city'],
    'country out of reach' => [['country' => 'BR'], 'country'],
    'no country' => [['country' => ''], 'country'],
]);

it('still shows the free text address of the first orders', function (): void {
    $order = placeOrder(customer: $customer = (string) Str::uuid7());
    DB::table('orders')->update(['shipping_country' => null, 'shipping_address' => 'Old Lane 5, Ghent']);

    $this->withCookie('crema_customer', $customer)->get("/orders/{$order->number}")->assertOk()->assertSee('Old Lane 5, Ghent');
});

it('keeps an order private to the customer who placed it', function (): void {
    $order = placeOrder();

    $this->get("/orders/{$order->number}")->assertNotFound();
    $this->get("/orders/{$order->number}/status")->assertNotFound();
    $this->post("/orders/{$order->number}/pay")->assertNotFound();
});

it('T07 sells the last bag once', function (): void {
    setStock('FIL-ETHIO-1000', 1);
    placeOrder(['FIL-ETHIO-1000' => 1]);

    expect(fn () => placeOrder(['FIL-ETHIO-1000' => 1]))->toThrow(OutOfStock::class)
        ->and(DB::table('orders')->count())->toBe(1);
});

it('counts reservations for 15 minutes, with or without the expiry job', function (): void {
    $order = placeOrder(['ESP-HOUSE-250' => 4]);
    expect(available('ESP-HOUSE-250'))->toBe(200);

    $this->travel(16)->minutes();
    expect(available('ESP-HOUSE-250'))->toBe(204)
        ->and(shopOrder($order)->status)->toBe(OrderStatus::Reserved);

    (new ExpireReservations)->handle();
    expect(shopOrder($order)->status)->toBe(OrderStatus::Expired);
});

it('counts paid and sent orders until the ERP has issued them', function (): void {
    $order = paidOrder();
    runWorker();
    expect(available('ESP-HOUSE-250'))->toBe(202);

    app(Orders::class)->advanceTo($order->number, OrderStatus::Shipped);
    setStock('ESP-HOUSE-250', 202);
    expect(available('ESP-HOUSE-250'))->toBe(202);
});

it('fixes the price at checkout', function (): void {
    $order = placeOrder();
    $this->actingAs(person(Role::Catalogue))->patch('/control/products/ESP-HOUSE-250', ['price' => '12.00'])->assertRedirect();

    expect(shopOrder($order)->itemsTotal->amount)->toBe('43.00')
        ->and(placeOrder()->itemsTotal->amount)->toBe('48.00');
});

it('returns to the cart when somebody else was faster', function (): void {
    $this->post('/cart', ['sku' => 'FIL-ETHIO-1000', 'quantity' => 5]);
    setStock('FIL-ETHIO-1000', 3);

    $this->post('/checkout', checkoutForm())
        ->assertRedirect('/cart')->assertSessionHas('refused', 'Only 3 of Ethiopia Filter 1 kg left. Change the quantity to continue.');
});

it('delivers a correctly signed event from the simulated provider', function (): void {
    Http::fake(['*' => Http::response()]);
    $order = placeOrder();
    app()->call([new DeliverPaymentEvent($order->number, $order->total()->amount), 'handle']);

    Http::assertSent(function (Request $request) use ($order): bool {
        return deliverPaymentWebhook($order, signature: 'x')->status() === 401
            && $this->call('POST', '/webhooks/payments', server: [
                'HTTP_X_PAYMENT_SIGNATURE' => $request->header('X-Payment-Signature')[0], 'CONTENT_TYPE' => 'application/json',
            ], content: $request->body())->json('outcome') === 'recorded';
    });
});
