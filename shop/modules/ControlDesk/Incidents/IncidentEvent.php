<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the audit trail. Lines are only ever added.
 *
 * @property CarbonImmutable $at
 * @property string $actor
 * @property string $action
 * @property string $detail
 */
final class IncidentEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}
