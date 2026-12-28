<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Crema\ControlDesk\Ai\AiFailed;
use Crema\ControlDesk\Costs\BudgetReached;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Only the worker can reach a model, so the Control Desk queues the evaluation. */
final class EvaluatePrompt implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $key, public readonly int $version)
    {
        // Orders go first.
        $this->onQueue('evaluations');
    }

    public function handle(Evaluator $evaluator): void
    {
        try {
            $evaluator->evaluate($this->key, $this->version);
        } catch (BudgetReached|AiFailed|PromptRuleBroken $error) {
            Log::warning("Evaluation of {$this->key} v{$this->version} stopped: {$error->getMessage()}");
        }
    }
}
