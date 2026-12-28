<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Crema\ControlDesk\Ai\AiAnswer;
use Crema\ControlDesk\Ai\AiProvider;
use Crema\ControlDesk\Ai\AiRequest;
use Crema\ControlDesk\Costs\Budget;
use Crema\ControlDesk\Costs\BudgetReached;
use Crema\ControlDesk\Costs\PriceList;

/** The single way to call a model: checks the budget first and records every call (FR07). */
final readonly class PromptRunner
{
    public function __construct(private AiProvider $provider, private PriceList $prices, private Budget $budget) {}

    public function provider(): AiProvider
    {
        return $this->provider;
    }

    /**
     * @param  array<string, string>  $variables
     * @param  callable(AiAnswer): array{AiRunResult, string|null}  $judge
     */
    public function run(PromptVersion $prompt, string $case, array $variables, callable $judge, ?string $evaluationRunId = null): AiRun
    {
        if ($this->budget->isReached()) {
            throw new BudgetReached;
        }

        $price = $this->prices->for($this->provider);
        $answer = $this->provider->answer(new AiRequest(
            $prompt->prompt_key, $prompt->version, $case, PromptRenderer::render($prompt, $variables),
        ));
        [$result, $detail] = $judge($answer);

        return AiRun::query()->create([
            'evaluation_run_id' => $evaluationRunId,
            'prompt_key' => $prompt->prompt_key,
            'version' => $prompt->version,
            'case_name' => $case,
            'provider' => $this->provider->name(),
            'model' => $answer->model,
            'input_tokens' => $answer->inputTokens,
            'output_tokens' => $answer->outputTokens,
            'input_price' => $price['input'],
            'output_price' => $price['output'],
            'cost' => PriceList::cost($price, $answer),
            'billed' => $this->provider->isBilled(),
            'duration_ms' => $answer->durationMs,
            'result' => $result,
            'detail' => $detail,
            'output' => $answer->text,
            'created_at' => now(),
        ]);
    }
}
