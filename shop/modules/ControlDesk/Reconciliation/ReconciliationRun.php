<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Reconciliation;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property CarbonImmutable $started_at
 * @property int $orders_checked
 * @property int $differences
 * @property string|null $error
 */
final class ReconciliationRun extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_at' => 'datetime'];
    }
}
