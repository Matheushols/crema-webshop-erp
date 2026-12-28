<?php

declare(strict_types=1);

namespace Crema\Ordering\Http;

use Crema\Ordering\Contracts\CurrentCustomer;
use Crema\Ordering\Contracts\OrderSummary;
use Crema\Ordering\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/** Guests have no account: an encrypted, HTTP-only cookie remembers who placed which order. */
final class CookieCustomer implements CurrentCustomer
{
    public const string COOKIE = 'crema_customer';

    private const int YEAR_IN_MINUTES = 525600;

    private ?string $id = null;

    public function __construct(private readonly Request $request) {}

    public function id(): string
    {
        if ($this->id === null) {
            $cookie = $this->request->cookie(self::COOKIE);
            $this->id = is_string($cookie) && Str::isUuid($cookie) ? $cookie : (string) Str::uuid7();
            Cookie::queue(Cookie::make(self::COOKIE, $this->id, self::YEAR_IN_MINUTES, httpOnly: true, sameSite: 'lax'));
        }

        return $this->id;
    }

    public function order(string $number): ?OrderSummary
    {
        return Order::query()->with('lines')->where('customer_id', $this->id())->find($number)?->summary();
    }

    public function parcelLabel(string $number): array
    {
        return Order::query()->where('customer_id', $this->id())->find($number)?->parcelLabel() ?? [];
    }
}
