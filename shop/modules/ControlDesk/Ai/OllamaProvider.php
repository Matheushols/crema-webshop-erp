<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;

/** A local open model. Start it with the "ai" profile. */
final readonly class OllamaProvider implements AiProvider
{
    public function __construct(
        private Factory $http,
        private string $url,
        private string $model,
        private int $timeoutSeconds,
        private int $maxOutputTokens,
    ) {}

    public function name(): string
    {
        return 'ollama';
    }

    public function isBilled(): bool
    {
        return false;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function answer(AiRequest $request): AiAnswer
    {
        $startedAt = hrtime(true);

        try {
            $response = $this->http->timeout($this->timeoutSeconds)->post("{$this->url}/api/generate", [
                'model' => $this->model, 'prompt' => $request->text, 'stream' => false,
                'options' => ['num_predict' => $this->maxOutputTokens],
            ]);
        } catch (ConnectionException $error) {
            throw new AiFailed('Ollama does not answer. Is the "ai" profile running? '.$error->getMessage());
        }

        $text = $response->json('response');

        if ($response->failed() || ! is_string($text)) {
            throw new AiFailed("Ollama answered {$response->status()}. Has the model {$this->model} been pulled?");
        }
        $count = static fn (string $key): int => is_int($value = $response->json($key)) ? $value : 0;

        return new AiAnswer(
            $text, $this->model, $count('prompt_eval_count'), $count('eval_count'), intdiv(hrtime(true) - $startedAt, 1_000_000),
        );
    }
}
