<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string|null $evaluation_run_id
 * @property string $prompt_key
 * @property int $version
 * @property string $case_name
 * @property string $provider
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string|int|float $cost
 * @property bool $billed
 * @property int $duration_ms
 * @property AiRunResult $result
 * @property string|null $detail
 * @property string $output
 * @property CarbonImmutable $created_at
 */
final class AiRun extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['billed' => 'boolean', 'result' => AiRunResult::class, 'created_at' => 'datetime'];
    }
}
