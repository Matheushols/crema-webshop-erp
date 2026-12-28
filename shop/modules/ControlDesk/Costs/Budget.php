<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Costs;

use Crema\ControlDesk\Prompts\AiRun;

/** Real spend of this month against the limit. */
final readonly class Budget
{
    private const int WARN_AT_PERCENT = 80;

    public function __construct(public string $limit) {}

    /** @return numeric-string */
    public function spent(): string
    {
        $sum = AiRun::query()->where('billed', true)->where('created_at', '>=', now()->startOfMonth())->sum('cost');

        return bcadd(number_format((float) $sum, 6, '.', ''), '0', 6);
    }

    public function percentUsed(): int
    {
        $limit = is_numeric($this->limit) ? $this->limit : '0';

        return bccomp($limit, '0', 6) <= 0 ? 100 : (int) bcdiv(bcmul($this->spent(), '100', 6), $limit, 0);
    }

    public function isReached(): bool
    {
        return $this->percentUsed() >= 100;
    }

    public function needsWarning(): bool
    {
        return $this->percentUsed() >= self::WARN_AT_PERCENT;
    }
}
