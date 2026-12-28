<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

/** Imports the prompt files into the registry. Files are reviewed like code; the registry is what runs. */
final readonly class PromptLibrary
{
    public function __construct(private ConnectionInterface $db, private string $promptsPath, private string $evaluationsPath) {}

    /** @return list<string> what changed */
    public function import(): array
    {
        return $this->db->transaction(function (): array {
            $changes = [];
            foreach (File::directories($this->promptsPath) as $directory) {
                $changes = [...$changes, ...$this->importPrompt(is_string($directory) ? $directory : '')];
            }

            return $changes;
        });
    }

    /** @return list<string> */
    private function importPrompt(string $directory): array
    {
        $key = basename($directory);
        $meta = self::json("{$directory}/prompt.json", [
            'kind' => ['required', 'in:build,runtime'],
            'title' => ['required', 'string'],
            'pass_score' => ['required', 'numeric', 'between:0.5,1'],
            'variables' => ['required', 'array'],
            'variables.*' => ['string'],
            'data_variables' => ['present', 'array'],
            'data_variables.*' => ['string'],
            // Was already in use before the registry existed, so it starts as the active version.
            'in_use_before_registry' => ['nullable', 'integer'],
        ]);
        $isNew = Prompt::query()->find($key) === null;
        Prompt::query()->updateOrCreate(['key' => $key], [
            'kind' => $meta['kind'], 'title' => $meta['title'], 'pass_score' => $meta['pass_score'],
        ]);

        $changes = [];
        foreach (File::glob("{$directory}/v*.md") as $file) {
            $changes = [...$changes, ...$this->importVersion($key, $file, [
                'declared' => $meta['variables'], 'data' => $meta['data_variables'],
            ])];
        }

        if ($isNew && is_int($meta['in_use_before_registry'] ?? null)) {
            PromptVersion::get($key, $meta['in_use_before_registry'])->moveTo(PromptStatus::Active, [
                'activated_by' => 'before the registry', 'activated_at' => now(),
            ]);
            Prompt::query()->whereKey($key)->update(['active_version' => $meta['in_use_before_registry']]);
        }

        $this->importCases($key);

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return list<string>
     */
    private function importVersion(string $key, string $file, array $variables): array
    {
        $text = str_replace("\r\n", "\n", File::get($file));

        if (preg_match('/v(\d+)\.md$/', $file, $number) !== 1
            || preg_match('/^---\nauthor: (.+)\nreason: (.+)\n---\n(.+)$/s', $text, $parts) !== 1) {
            throw new PromptRuleBroken("{$file} needs a front matter with author and reason.");
        }

        $version = (int) $number[1];
        $body = trim($parts[3]);
        $declared = array_values(array_filter((array) $variables['declared'], is_string(...)));
        PromptRenderer::validate($body, $declared);

        $existing = PromptVersion::of($key)->where('version', $version)->first();

        if ($existing !== null) {
            // BR07: any edit creates a new version.
            if ($existing->body !== $body) {
                throw new PromptRuleBroken("{$key} v{$version} was edited. Versions are immutable: add v".($version + 1).' instead.');
            }

            return [];
        }

        PromptVersion::query()->create([
            'prompt_key' => $key, 'version' => $version, 'body' => $body, 'variables' => $variables,
            'status' => PromptStatus::Draft, 'author' => trim($parts[1]), 'reason' => trim($parts[2]),
        ]);

        return ["{$key} v{$version}"];
    }

    private function importCases(string $key): void
    {
        $data = self::json("{$this->evaluationsPath}/{$key}/cases.json", [
            'cases' => ['required', 'array', 'min:1'],
            'cases.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'cases.*.critical' => ['required', 'boolean'],
            'cases.*.variables' => ['required', 'array'],
            'cases.*.checks' => ['present', 'array'],
        ]);
        $names = [];

        foreach (is_array($data['cases']) ? array_values($data['cases']) : [] as $position => $case) {
            if (! is_array($case)) {
                continue;
            }
            $names[] = $case['name'];
            $values = [
                'critical' => $case['critical'],
                'variables' => json_encode($case['variables'], JSON_THROW_ON_ERROR),
                'checks' => json_encode($case['checks'], JSON_THROW_ON_ERROR),
                'position' => $position,
            ];
            $this->db->table('evaluation_cases')->updateOrInsert(['prompt_key' => $key, 'name' => $case['name']], $values);
        }

        $this->db->table('evaluation_cases')->where('prompt_key', $key)->whereNotIn('name', $names)->delete();
    }

    /**
     * @param  array<string, list<string>>  $rules
     * @return array<string, mixed>
     */
    public static function json(string $file, array $rules): array
    {
        $data = json_decode(File::get($file), true, flags: JSON_THROW_ON_ERROR);
        $validator = Validator::make(is_array($data) ? $data : [], $rules);

        if ($validator->fails()) {
            throw new PromptRuleBroken("{$file}: ".$validator->errors()->first());
        }
        $clean = [];
        foreach ($validator->validated() as $name => $value) {
            $clean[(string) $name] = $value;
        }

        return $clean;
    }
}
