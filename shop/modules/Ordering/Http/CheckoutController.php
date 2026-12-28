<?php

declare(strict_types=1);

namespace Crema\Ordering\Http;

use App\Support\Money;
use Closure;
use Crema\Ordering\Contracts\Address;
use Crema\Ordering\Contracts\Checkout;
use Crema\Ordering\Contracts\Country;
use Crema\Ordering\Contracts\CurrentCustomer;
use Crema\Ordering\Contracts\CustomerDetails;
use Crema\Ordering\Contracts\OutOfStock;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class CheckoutController
{
    public function __construct(private Cart $cart, private Checkout $checkout, private CurrentCustomer $customer) {}

    public function show(): View|RedirectResponse
    {
        if ($this->cart->quantities() === []) {
            return redirect()->route('cart');
        }
        $shipping = Money::of(config()->string('crema.shop.shipping'));

        return view('ordering::checkout', [
            'countries' => Country::cases(),
            'lines' => $this->cart->lines(),
            'itemsTotal' => $this->cart->total(),
            'shipping' => $shipping,
            'total' => $this->cart->total()->plus($shipping),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $country = Country::tryFrom($request->string('country')->toString());
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'country' => ['required', Rule::enum(Country::class)],
            'street' => ['required', 'string', 'max:120', 'regex:'.Address::NAME, function (string $field, mixed $street, Closure $fail) use ($request): void {
                // Browsers like to fill in both together, and "Main Street 12 12" does not arrive.
                if (is_string($street) && str_ends_with($street, ' '.$request->string('house_number')->toString())) {
                    $fail('Leave the house number out of the street. It has its own field.');
                }
            }],
            'house_number' => ['required', 'string', 'regex:'.Address::HOUSE_NUMBER],
            'box' => ['nullable', 'string', 'max:10'],
            'postcode' => ['required', 'string', 'max:20', function (string $field, mixed $postcode, Closure $fail) use ($country): void {
                if ($country !== null && is_string($postcode) && $country->postcode($postcode) === null) {
                    $fail("Write it like {$country->postcodeExample()}.");
                }
            }],
            'city' => ['required', 'string', 'max:80', 'regex:'.Address::NAME],
        ], [
            'required' => 'Fill this in, so that the parcel arrives.',
            'country' => 'Choose a country we deliver to.',
            'street.regex' => 'Enter the name of the street.',
            'house_number.regex' => 'Enter a house number, such as 12, 12A or 12-14.',
            'city.regex' => 'Enter the name of the city.',
        ]);

        if ($this->cart->quantities() === []) {
            return redirect()->route('cart');
        }

        try {
            $order = $this->checkout->place($this->cart->quantities(), new CustomerDetails(
                $this->customer->id(),
                $request->string('name')->toString(),
                $request->string('email')->toString(),
                new Address(
                    $request->string('street')->toString(),
                    $request->string('house_number')->toString(),
                    $request->filled('box') ? $request->string('box')->toString() : null,
                    $request->string('postcode')->toString(),
                    $request->string('city')->toString(),
                    Country::from($request->string('country')->toString()),
                ),
            ));
        } catch (OutOfStock $error) {
            return redirect()->route('cart')->with('refused', $error->getMessage().' Change the quantity to continue.');
        }
        $this->cart->clear();

        return redirect()->route('order', $order->number);
    }
}
