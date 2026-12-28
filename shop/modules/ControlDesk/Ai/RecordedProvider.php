<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Ai;

use Crema\ControlDesk\Prompts\PromptLibrary;
use Illuminate\Support\Facades\File;

/** Replays stored answers. Free, repeatable, and says nothing about how good a current model is (ADR-004). */
final readonly class RecordedProvider implements AiProvider
{
    public const string MODEL = 'recorded-example';

    public function __construct(private string $evaluationsPath) {}

    public function name(): string
    {
        return 'recorded';
    }

    public function isBilled(): bool
    {
        return false;
    }

    public function model(): string
    {
        return self::MODEL;
    }

    public function answer(AiRequest $request): AiAnswer
    {
        $file = "{$this->evaluationsPath}/{$request->promptKey}/recorded/v{$request->version}.json";

        if (! File::exists($file)) {
            throw new AiFailed("There is no recording for {$request->promptKey} v{$request->version}.");
        }

        $recording = PromptLibrary::json($file, [
            'input_tokens' => ['required', 'integer'],
            'output_tokens' => ['required', 'integer'],
            'duration_ms' => ['required', 'integer'],
            'answers' => ['required', 'array'],
            'answers.*.output' => ['required', 'string'],
            'answers.*.gate_passed' => ['nullable', 'boolean'],
            'answers.*.gate_detail' => ['nullable', 'string'],
        ]);
        $answer = is_array($recording['answers']) ? ($recording['answers'][$request->caseName] ?? null) : null;

        if (! is_array($answer) || ! is_string($answer['output'] ?? null)) {
            throw new AiFailed("The recording has no answer for {$request->caseName}.");
        }
        $number = static fn (string $key): int => is_int($recording[$key]) ? $recording[$key] : 0;

        return new AiAnswer(
            $answer['output'], self::MODEL, $number('input_tokens'), $number('output_tokens'), $number('duration_ms'),
            is_bool($answer['gate_passed'] ?? null) ? $answer['gate_passed'] : null,
            is_string($answer['gate_detail'] ?? null) ? $answer['gate_detail'] : null,
        );
    }
}
