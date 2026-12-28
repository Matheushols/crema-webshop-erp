<?php

declare(strict_types=1);

namespace Crema\Ordering\Http;

use Crema\Ordering\Contracts\CurrentCustomer;
use Crema\Ordering\Contracts\OrderStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

/** Somebody else's order looks exactly like an order that does not exist. */
final readonly class OrderController
{
    public function __construct(private CurrentCustomer $customer) {}

    public function show(string $number): View
    {
        return view('ordering::order', [
            'order' => $this->customer->order($number) ?? abort(404),
            'parcelLabel' => $this->customer->parcelLabel($number),
            'steps' => [OrderStatus::Reserved, OrderStatus::Paid, OrderStatus::SentToErp, OrderStatus::Shipped, OrderStatus::Completed],
        ]);
    }

    public function status(string $number): JsonResponse
    {
        return response()->json(['status' => ($this->customer->order($number) ?? abort(404))->status->value]);
    }
}
