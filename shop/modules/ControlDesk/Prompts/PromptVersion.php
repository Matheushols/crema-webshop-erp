<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $prompt_key
 * @property int $version
 * @property string $body
 * @property array{declared: list<string>, data: list<string>} $variables
 * @property PromptStatus $status
 * @property string $author
 * @property string $reason
 * @property string|null $activated_by
 * @property CarbonImmutable|null $activated_at
 */
final class PromptVersion extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'version';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PromptStatus::class, 'variables' => 'array', 'activated_at' => 'datetime'];
    }

    /** @return Builder<self> */
    public static function of(string $key): Builder
    {
        return self::query()->where('prompt_key', $key);
    }

    public static function get(string $key, int $version): self
    {
        return self::of($key)->where('version', $version)->first()
            ?? throw new PromptRuleBroken("Prompt {$key} has no version {$version}.");
    }

    /**
     * The key has two columns, which Eloquent does not know how to save.
     *
     * @param  array<string, mixed>  $extra
     */
    public function moveTo(PromptStatus $status, array $extra = []): void
    {
        self::of($this->prompt_key)->where('version', $this->version)->update(['status' => $status->value, ...$extra]);
        $this->status = $status;
    }
}
