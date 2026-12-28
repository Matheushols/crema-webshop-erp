<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $discrepancy_id
 * @property Severity $severity
 * @property IncidentStatus $status
 * @property string|null $approved_by
 * @property string|null $resolution
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $resolved_at
 * @property Discrepancy $discrepancy
 * @property Collection<int, IncidentEvent> $events
 */
final class Incident extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'severity' => Severity::class, 'status' => IncidentStatus::class,
            'opened_at' => 'datetime', 'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Discrepancy, $this> */
    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(Discrepancy::class);
    }

    /** @return HasMany<IncidentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(IncidentEvent::class)->orderBy('id');
    }
}
