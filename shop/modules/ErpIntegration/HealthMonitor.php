<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Crema\ErpIntegration\Contracts\ErpHealth;
use Crema\ErpIntegration\Contracts\OutboxStatus;
use Illuminate\Database\ConnectionInterface;

/** Remembers when the ERP last answered, and wakes the waiting orders when it comes back. */
final readonly class HealthMonitor implements ErpHealth
{
    /** Shorter gaps are left to the retry policy, whose first waits are 1 and 5 minutes. */
    private const int OUTAGE_MINUTES = 5;

    public function __construct(private ConnectionInterface $db, private int $warnAfterMinutes) {}

    public function answered(): void
    {
        $since = $this->unavailableSince();
        $this->write(['last_success_at' => now(), 'unavailable_since' => null, 'last_error' => null]);

        if ($since !== null && $since->diffInMinutes(now()) >= self::OUTAGE_MINUTES) {
            // Hourly retries would leave orders waiting long after a long outage ends.
            $this->db->table('erp_outbox')
                ->where('status', OutboxStatus::Pending->value)
                ->where('next_attempt_at', '>', now())
                ->update(['next_attempt_at' => now()]);
        }
    }

    public function failed(string $error): void
    {
        $this->write(['unavailable_since' => $this->unavailableSince() ?? now(), 'last_error' => mb_substr($error, 0, 500)]);
    }

    public function unavailableSince(): ?CarbonInterface
    {
        return $this->time('unavailable_since');
    }

    public function lastSuccessAt(): ?CarbonInterface
    {
        return $this->time('last_success_at');
    }

    public function needsWarning(): bool
    {
        $since = $this->unavailableSince();

        return $since !== null && $since->diffInMinutes(now()) >= $this->warnAfterMinutes;
    }

    private function time(string $column): ?CarbonInterface
    {
        $value = $this->db->table('erp_health')->where('id', 1)->value($column);

        return is_string($value) ? CarbonImmutable::parse($value, 'UTC') : null;
    }

    /** @param array<string, mixed> $values */
    private function write(array $values): void
    {
        $this->db->table('erp_health')->updateOrInsert(['id' => 1], $values);
    }
}
