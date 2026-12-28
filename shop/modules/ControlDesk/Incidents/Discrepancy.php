<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string|null $run_id
 * @property DiscrepancyType $type
 * @property string $reference
 * @property array<string, mixed> $evidence
 */
final class Discrepancy extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => DiscrepancyType::class, 'evidence' => 'array'];
    }
}
