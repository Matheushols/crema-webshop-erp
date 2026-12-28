<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Crema\ControlDesk\Ai\AiAnswer;
use Crema\ControlDesk\Ai\AiFailed;
use Crema\ControlDesk\Contracts\RuntimePrompts;
use Crema\ControlDesk\Costs\BudgetReached;
use Illuminate\Support\Facades\Log;

/** The shop never depends on a model: no active version, no budget or a bad answer all mean "no text". */
final readonly class CheckedRuntimePrompts implements RuntimePrompts
{
    public function __construct(private PromptRegistry $registry, private PromptRunner $runner) {}

    public function text(string $promptKey, string $subject, array $variables): ?string
    {
        $prompt = $this->registry->active($promptKey);

        if ($prompt === null) {
            return null;
        }

        try {
            $run = $this->runner->run($prompt, $subject, $variables, static function (AiAnswer $answer) use ($variables): array {
                $problem = OutputChecks::problem($answer->text, $variables['facts'] ?? '', []);

                return [$problem === null ? AiRunResult::Accepted : AiRunResult::Failed, $problem];
            });
        } catch (BudgetReached|AiFailed|PromptRuleBroken $error) {
            Log::warning("No text from {$promptKey} for {$subject}: {$error->getMessage()}");

            return null;
        }

        return $run->result === AiRunResult::Accepted ? trim($run->output) : null;
    }
}
