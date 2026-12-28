<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Crema\Catalog\Contracts\StockOnHand;
use Crema\ErpIntegration\Contracts\ErpGateway;
use Crema\ErpIntegration\Contracts\ErpHealth;
use Crema\ErpIntegration\Contracts\ErpMirror;
use Crema\ErpIntegration\Contracts\Exports;
use Crema\Ordering\Contracts\OrderPaid;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class ErpIntegrationServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        Exports::class => Outbox::class,
        ErpMirror::class => Mirror::class,
        StockOnHand::class => Mirror::class,
        ErpHealth::class => HealthMonitor::class,
    ];

    public function register(): void
    {
        // One instance per process: it keeps the CSRF token between calls.
        $this->app->singleton(ErpGateway::class, ODataErpGateway::class);

        foreach ([
            '$baseUrl' => 'base_url', '$user' => 'user', '$password' => 'password', '$timeoutSeconds' => 'timeout_seconds',
            '$soldToParty' => 'sold_to_party', '$plant' => 'plant', '$rejectionReason' => 'rejection_reason',
        ] as $parameter => $key) {
            $this->app->when(ODataErpGateway::class)->needs($parameter)->giveConfig("crema.erp.{$key}");
        }
        $this->app->when(HealthMonitor::class)->needs('$warnAfterMinutes')->giveConfig('crema.erp.warn_after_minutes');
    }

    public function boot(): void
    {
        // Synchronous on purpose: the outbox row belongs to the payment transaction.
        Event::listen(OrderPaid::class, [Outbox::class, 'queue']);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new DrainOutbox)->everyTenSeconds();
            $schedule->job(new RefreshErpCopy)->everyThirtySeconds();
        });
    }
}
