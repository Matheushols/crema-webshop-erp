<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $prompt_key
 * @property int $version
 * @property string $state RUNNING, FINISHED or ABORTED
 * @property int $passed
 * @property int $total
 * @property bool $critical_failure
 * @property string|int|float $cost
 * @property CarbonImmutable $started_at
 * @property Collection<int, AiRun> $aiRuns
 */
final class EvaluationRun extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['critical_failure' => 'boolean', 'started_at' => 'datetime'];
    }

    /** @return HasMany<AiRun, $this> */
    public function aiRuns(): HasMany
    {
        return $this->hasMany(AiRun::class);
    }
}
