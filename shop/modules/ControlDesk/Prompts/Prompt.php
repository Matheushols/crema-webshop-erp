<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $key
 * @property PromptKind $kind
 * @property string $title
 * @property string|int|float $pass_score
 * @property int|null $active_version
 * @property Collection<int, PromptVersion> $versions
 * @property Collection<int, EvaluationCase> $cases
 */
final class Prompt extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => PromptKind::class];
    }

    /** @return HasMany<PromptVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(PromptVersion::class, 'prompt_key', 'key')->orderByDesc('version');
    }

    /** @return HasMany<EvaluationCase, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(EvaluationCase::class, 'prompt_key', 'key')->orderBy('position');
    }
}
