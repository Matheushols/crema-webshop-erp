<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Commands;

use Crema\ControlDesk\Ai\AiFailed;
use Crema\ControlDesk\Costs\BudgetReached;
use Crema\ControlDesk\Prompts\AiRun;
use Crema\ControlDesk\Prompts\AiRunResult;
use Crema\ControlDesk\Prompts\EvaluationCase;
use Crema\ControlDesk\Prompts\EvaluationRun;
use Crema\ControlDesk\Prompts\Evaluator;
use Crema\ControlDesk\Prompts\PromptRuleBroken;
use Crema\ControlDesk\Prompts\PromptVersion;
use Illuminate\Console\Command;

/** The steps behind scripts/evaluate-live.sh. The application asks for patches; only the host runs them. */
final class PromptsLive extends Command
{
    protected $signature = 'prompts:live
        {step : start, ask, result, finish or abort}
        {target : the prompt key to start, or the run id}
        {case? : the case name}
        {--prompt-version= : start: the version to evaluate}
        {--passed : result: the gate passed}
        {--detail= : result: why the gate failed}';

    protected $description = 'One step of a live build evaluation (used by scripts/evaluate-live.sh)';

    protected $hidden = true;

    public function handle(Evaluator $evaluator): int
    {
        try {
            return match ($this->argument('step')) {
                'start' => $this->start($evaluator),
                'ask' => $this->requestPatch($evaluator),
                'result' => $this->result(),
                'finish' => $this->finish($evaluator),
                'abort' => $this->abort($evaluator),
                default => throw new PromptRuleBroken('Unknown step.'),
            };
        } catch (PromptRuleBroken|BudgetReached|AiFailed $error) {
            $this->getOutput()->getErrorStyle()->error($error->getMessage());

            return self::FAILURE;
        }
    }

    /** Prints the run id and then one case name per line. */
    private function start(Evaluator $evaluator): int
    {
        $run = $evaluator->start($this->argument('target'), (int) $this->option('prompt-version'));
        $this->line($run->id);
        foreach (EvaluationCase::query()->where('prompt_key', $run->prompt_key)->orderBy('position')->pluck('name') as $name) {
            $this->line(is_string($name) ? $name : '');
        }

        return self::SUCCESS;
    }

    /** Prints the patch, but only when it still has to go through the gate. */
    private function requestPatch(Evaluator $evaluator): int
    {
        $run = $this->evaluation();
        $case = EvaluationCase::query()->where('prompt_key', $run->prompt_key)->where('name', $this->argument('case'))->firstOrFail();
        $answer = $evaluator->ask($run, $case);

        if ($answer->result === AiRunResult::WaitingForGate) {
            $this->getOutput()->write($answer->output);
        } else {
            $this->getOutput()->getErrorStyle()->writeln("{$case->name}: {$answer->result->value} {$answer->detail}");
        }

        return self::SUCCESS;
    }

    private function result(): int
    {
        $changed = AiRun::query()
            ->where('evaluation_run_id', $this->evaluation()->id)
            ->where('case_name', $this->argument('case'))
            ->where('result', AiRunResult::WaitingForGate)
            ->update([
                'result' => ($this->option('passed') ? AiRunResult::Accepted : AiRunResult::Failed)->value,
                'detail' => $this->option('detail'),
            ]);

        if ($changed !== 1) {
            throw new PromptRuleBroken('No patch of this case is waiting for the gate.');
        }

        return self::SUCCESS;
    }

    private function finish(Evaluator $evaluator): int
    {
        $run = $evaluator->finish($this->evaluation());
        $this->line("Passed {$run->passed} of {$run->total}, cost \${$run->cost}. {$run->prompt_key} v{$run->version}: "
            .PromptVersion::get($run->prompt_key, $run->version)->status->value);

        return self::SUCCESS;
    }

    private function abort(Evaluator $evaluator): int
    {
        $evaluator->abort($this->evaluation());

        return self::SUCCESS;
    }

    private function evaluation(): EvaluationRun
    {
        $run = EvaluationRun::query()->findOrFail($this->argument('target'));

        return $run->state === 'RUNNING' ? $run : throw new PromptRuleBroken('This evaluation is over.');
    }
}
