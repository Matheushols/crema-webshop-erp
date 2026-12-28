<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $prompt_key
 * @property string $name
 * @property bool $critical
 * @property array<string, string> $variables
 * @property array{max_characters?: int, required?: list<string>, forbidden?: list<string>} $checks
 */
final class EvaluationCase extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['critical' => 'boolean', 'variables' => 'array', 'checks' => 'array'];
    }
}
