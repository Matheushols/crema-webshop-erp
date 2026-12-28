<?php

declare(strict_types=1);

namespace Crema\Erp\FailureModes;

use Crema\Erp\Domain\Clock;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\OData\Catalogue;
use Crema\Erp\Persistence\Database;

/** Every setting has an expiry time, so a forgotten one switches itself off. */
final readonly class FailureSwitchboard
{
    public const int DEFAULT_MINUTES = 15;

    public const int DEFAULT_DELAY_MS = 8000;

    public function __construct(private Database $db, private Clock $clock) {}

    public function set(
        FailureMode $mode,
        string $service = '',
        ?int $count = null,
        int $probability = 100,
        int $minutes = self::DEFAULT_MINUTES,
        int $delayMs = self::DEFAULT_DELAY_MS,
    ): void {
        if ($service !== '' && ! in_array($service, Catalogue::services(), true)) {
            throw DomainError::invalid("Unknown service {$service}.");
        }
        if ($probability < 1 || $probability > 100 || $minutes < 1 || $minutes > 1440
            || $delayMs < 0 || $delayMs > 60000 || ($count !== null && $count < 1)) {
            throw DomainError::invalid('Out of range: probability 1-100, minutes 1-1440, delay 0-60000 ms, count from 1.');
        }

        $this->db->run('DELETE FROM failure_mode WHERE mode = ? AND service = ?', [$mode->value, $service]);
        $this->db->insert('failure_mode', [
            'mode' => $mode->value, 'service' => $service, 'probability' => $probability, 'remaining' => $count,
            'delay_ms' => $delayMs, 'expires_at' => $this->clock->now()->getTimestamp() + $minutes * 60,
        ]);
    }

    public function clear(): void
    {
        $this->db->run('DELETE FROM failure_mode');
    }

    /** @return list<array<string, string|null>> */
    public function active(): array
    {
        return $this->db->all(
            "SELECT *, strftime('%H:%M:%S', expires_at, 'unixepoch') AS until FROM failure_mode
             WHERE expires_at > ? AND (remaining IS NULL OR remaining > 0) ORDER BY mode, service",
            [$this->clock->now()->getTimestamp()],
        );
    }

    /** Whether the mode strikes now. Uses up one of its remaining times. Returns the delay, for `slow`. */
    public function strikes(FailureMode $mode, string $service): ?int
    {
        foreach ($this->active() as $setting) {
            if ($setting['mode'] !== $mode->value || ! in_array($setting['service'], ['', $service], true)) {
                continue;
            }
            if (random_int(1, 100) > (int) $setting['probability']) {
                continue;
            }

            $taken = $this->db->run(
                'UPDATE failure_mode SET remaining = remaining - 1
                 WHERE mode = ? AND service = ? AND (remaining IS NULL OR remaining > 0)',
                [$mode->value, (string) $setting['service']],
            );

            if ($taken === 1) {
                return (int) $setting['delay_ms'];
            }
        }

        return null;
    }
}
