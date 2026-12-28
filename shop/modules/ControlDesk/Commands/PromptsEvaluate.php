<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Commands;

use Crema\ControlDesk\Ai\AiFailed;
use Crema\ControlDesk\Costs\BudgetReached;
use Crema\ControlDesk\Costs\CostReport;
use Crema\ControlDesk\Prompts\AiRun;
use Crema\ControlDesk\Prompts\EvaluationCase;
use Crema\ControlDesk\Prompts\Evaluator;
use Crema\ControlDesk\Prompts\PromptRuleBroken;
use Crema\ControlDesk\Prompts\PromptVersion;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class PromptsEvaluate extends Command
{
    protected $signature = 'prompts:evaluate {key} {--prompt-version= : The version to evaluate}';

    protected $description = 'Run the evaluation cases of a prompt version and decide whether it passes';

    public function handle(Evaluator $evaluator): int
    {
        $key = $this->argument('key');
        $version = (int) $this->option('prompt-version');

        try {
            $run = $evaluator->evaluate($key, $version);
        } catch (ModelNotFoundException) {
            $this->error("There is no prompt {$key}.");

            return self::FAILURE;
        } catch (PromptRuleBroken|BudgetReached|AiFailed $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $critical = EvaluationCase::query()->where('prompt_key', $key)->where('critical', true)->pluck('name')->all();
        $this->table(['Case', 'Critical', 'Result', 'Detail'], array_values($run->aiRuns()->get()->map(static fn (AiRun $case): array => [
            $case->case_name, in_array($case->case_name, $critical, true) ? 'yes' : '', $case->result->value, $case->detail ?? '',
        ])->all()));

        $cost = number_format((float) $run->cost, 6, '.', '');
        $perAccepted = CostReport::perAccepted($cost, $run->passed);
        $this->line("Passed {$run->passed} of {$run->total}. Cost \${$cost}, or ".($perAccepted === null ? 'nothing accepted' : "\${$perAccepted} per accepted result").'.');

        $status = PromptVersion::get($key, $version)->status;
        $this->line("<options=bold>{$key} v{$version}: {$status->value}</>".($run->critical_failure ? ' (a critical case failed)' : ''));

        return self::SUCCESS;
    }
}
