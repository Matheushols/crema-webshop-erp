<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Prompts;

use Crema\ControlDesk\Ai\AiAnswer;
use Crema\ControlDesk\Ai\AiFailed;
use Crema\ControlDesk\Costs\BudgetReached;

final readonly class Evaluator
{
    public function __construct(private PromptRunner $runner) {}

    /** Runs every case and decides. Only a draft changes status: other versions are just measured again. */
    public function evaluate(string $key, int $version): EvaluationRun
    {
        $prompt = Prompt::query()->with('cases')->findOrFail($key);

        if ($prompt->kind === PromptKind::Build && $this->runner->provider()->name() !== 'recorded') {
            throw new PromptRuleBroken('A live build evaluation needs the gate container. Start it on the host with scripts/evaluate-live.sh.');
        }

        $run = $this->start($key, $version);

        try {
            foreach ($prompt->cases as $case) {
                $this->ask($run, $case);
            }
        } catch (BudgetReached|AiFailed|PromptRuleBroken $error) {
            $this->abort($run);

            throw $error;
        }

        return $this->finish($run);
    }

    public function start(string $key, int $version): EvaluationRun
    {
        $prompt = PromptVersion::get($key, $version);

        if (in_array($prompt->status, [PromptStatus::Rejected, PromptStatus::Evaluating], true)) {
            throw new PromptRuleBroken($prompt->status === PromptStatus::Rejected
                ? "{$key} v{$version} was already rejected. Write a new version instead."
                : "{$key} v{$version} is being evaluated.");
        }
        if ($prompt->status === PromptStatus::Draft) {
            $prompt->moveTo(PromptStatus::Evaluating);
        }

        return EvaluationRun::query()->create([
            'prompt_key' => $key, 'version' => $version, 'state' => 'RUNNING', 'started_at' => now(),
        ]);
    }

    public function ask(EvaluationRun $run, EvaluationCase $case): AiRun
    {
        $kind = Prompt::query()->findOrFail($run->prompt_key)->kind;

        return $this->runner->run(
            PromptVersion::get($run->prompt_key, $run->version), $case->name, $case->variables,
            fn (AiAnswer $answer): array => $kind === PromptKind::Build
                ? $this->judgePatch($answer)
                : $this->judgeText($answer, $case),
            $run->id,
        );
    }

    /** BR09: a critical failure rejects the version, whatever the average. */
    public function finish(EvaluationRun $run): EvaluationRun
    {
        $prompt = Prompt::query()->with('cases')->findOrFail($run->prompt_key);
        $results = AiRun::query()->where('evaluation_run_id', $run->id)->pluck('result', 'case_name');
        $accepted = static fn (EvaluationCase $case): bool => ($results[$case->name] ?? null) === AiRunResult::Accepted;
        $passed = $prompt->cases->filter($accepted)->count();
        $total = $prompt->cases->count();
        $cost = AiRun::query()->where('evaluation_run_id', $run->id)->sum('cost');

        // A case without an answer counts as failed, so skipping one is never an advantage.
        $run->fill([
            'state' => 'FINISHED',
            'passed' => $passed,
            'total' => $total,
            'critical_failure' => $prompt->cases->contains(static fn (EvaluationCase $case): bool => $case->critical && ! $accepted($case)),
            'cost' => number_format((float) $cost, 6, '.', ''),
        ])->save();

        $version = PromptVersion::get($run->prompt_key, $run->version);
        if ($version->status === PromptStatus::Evaluating) {
            $scoreReached = $total > 0 && $passed / $total >= (float) $prompt->pass_score;
            $version->moveTo($scoreReached && ! $run->critical_failure ? PromptStatus::Approved : PromptStatus::Rejected);
        }

        return $run;
    }

    /** Nothing was decided, so the version goes back to where it was. */
    public function abort(EvaluationRun $run): void
    {
        $run->fill(['state' => 'ABORTED'])->save();
        $version = PromptVersion::get($run->prompt_key, $run->version);

        if ($version->status === PromptStatus::Evaluating) {
            $version->moveTo(PromptStatus::Draft);
        }
    }

    /** @return array{AiRunResult, string|null} */
    private function judgePatch(AiAnswer $answer): array
    {
        if (PatchInspector::files($answer->text) === []) {
            return [AiRunResult::Failed, 'The answer is not a patch.'];
        }
        if (($files = PatchInspector::needsReview($answer->text)) !== []) {
            return [AiRunResult::NeedsReview, 'Changes the gate: '.implode(', ', $files)];
        }

        return match ($answer->gatePassed) {
            null => [AiRunResult::WaitingForGate, null],
            true => [AiRunResult::Accepted, null],
            false => [AiRunResult::Failed, $answer->gateDetail],
        };
    }

    /** @return array{AiRunResult, string|null} */
    private function judgeText(AiAnswer $answer, EvaluationCase $case): array
    {
        $problem = OutputChecks::problem($answer->text, $case->variables['facts'] ?? '', $case->checks);

        return [$problem === null ? AiRunResult::Accepted : AiRunResult::Failed, $problem];
    }
}
