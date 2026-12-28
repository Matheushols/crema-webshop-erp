<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Messages\TextBlock;
use Anthropic\RequestOptions;

/**
 * The Claude API, with your own key.
 *
 * Refusal fallbacks to another model stay off on purpose: an evaluation measures the configured
 * model at a known price, so a refusal counts as a failed case.
 */
final readonly class AnthropicProvider implements AiProvider
{
    public function __construct(private Client $client, private string $model, private int $maxOutputTokens) {}

    public static function client(string $key, int $timeoutSeconds): Client
    {
        return new Client(apiKey: $key, requestOptions: RequestOptions::with(timeout: (float) $timeoutSeconds, maxRetries: 2));
    }

    public function name(): string
    {
        return 'anthropic';
    }

    public function isBilled(): bool
    {
        return true;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function answer(AiRequest $request): AiAnswer
    {
        $startedAt = hrtime(true);

        try {
            $message = $this->client->messages->create(
                model: $this->model,
                maxTokens: $this->maxOutputTokens,
                messages: [['role' => 'user', 'content' => $request->text]],
            );
        } catch (APIException $error) {
            throw new AiFailed('The Claude API call failed: '.$error->getMessage(), previous: $error);
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text .= $block->text;
            }
        }

        // The tokens were paid for, so an incomplete answer is returned, and judged, as a failure.
        return new AiAnswer(
            $message->stopReason === 'end_turn' ? $text : '',
            $this->model,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
            intdiv(hrtime(true) - $startedAt, 1_000_000),
        );
    }
}
