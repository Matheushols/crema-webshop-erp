<?php

declare(strict_types=1);

use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Outbox;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\FakeErp;

/* Real PostgreSQL locks, between real connections. */

/** @return list<string> the output of several processes started together */
function together(string $script, int $processes, string ...$arguments): array
{
    $running = array_map(fn (int $index) => tap(
        new Process([PHP_BINARY, __DIR__."/{$script}", (string) $index, ...$arguments]), fn (Process $process) => $process->start(),
    ), range(1, $processes));

    return array_map(function (Process $process): string {
        $process->wait();

        return trim($process->getOutput().$process->getErrorOutput());
    }, $running);
}

it('T02 lets one worker take an outbox row while the other skips it', function (): void {
    fakeErp();
    $first = paidOrder();
    $second = paidOrder();
    $erp = new FakeErp;
    app()->instance(ErpGateway::class, $erp);

    // Another worker is busy with the first order.
    $other = DB::connection('pgsql_second');
    $other->beginTransaction();
    $other->table('erp_outbox')->where('order_number', $first->number)->lockForUpdate()->first();

    app(Outbox::class)->drain();
    expect(array_column($erp->orders, 'reference'))->toBe([$second->number]);

    $other->rollBack(); // it died: the row is free again
    app(Outbox::class)->drain();
    expect(array_column($erp->orders, 'reference'))->toBe([$second->number, $first->number]);
});

it('T07 sells the last bag to one of several customers who buy at once', function (int $round): void {
    fakeErp();
    setStock('FIL-ETHIO-1000', 1);
    $results = together('buy.php', 4, (string) (microtime(true) + 1.5));
    sort($results);

    expect($results)->toBe(['bought', 'sold out', 'sold out', 'sold out'])
        ->and(DB::table('orders')->count())->toBe(1);
})->with([1, 2, 3]);

it('T01 records one payment when the same event arrives in parallel', function (): void {
    fakeErp();
    $order = placeOrder();
    $results = together('pay.php', 4, (string) (microtime(true) + 1.5), $order->number, $order->total()->amount);
    sort($results);

    expect($results)->toBe(['already_processed', 'already_processed', 'already_processed', 'recorded'])
        ->and(DB::table('erp_outbox')->count())->toBe(1);
});
