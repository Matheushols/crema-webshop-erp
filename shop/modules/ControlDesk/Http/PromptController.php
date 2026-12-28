<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Http;

use App\Auth\User;
use Crema\ControlDesk\Costs\Budget;
use Crema\ControlDesk\Costs\CostReport;
use Crema\ControlDesk\Prompts\EvaluatePrompt;
use Crema\ControlDesk\Prompts\EvaluationRun;
use Crema\ControlDesk\Prompts\Prompt;
use Crema\ControlDesk\Prompts\PromptRegistry;
use Crema\ControlDesk\Prompts\PromptRuleBroken;
use Crema\ControlDesk\Prompts\PromptVersion;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final readonly class PromptController
{
    public function __construct(private PromptRegistry $registry, private CostReport $costs) {}

    public function index(): View
    {
        return view('control::prompts', ['prompts' => Prompt::query()->with('versions')->orderBy('key')->get()]);
    }

    public function show(string $key): View
    {
        $prompt = Prompt::query()->with(['versions', 'cases'])->findOrFail($key);
        $runs = EvaluationRun::query()->with('aiRuns')->where('prompt_key', $key)->where('state', 'FINISHED')
            ->orderBy('started_at')->get()->keyBy('version');

        return view('control::prompt', [
            'prompt' => $prompt,
            'runs' => $runs, // the latest finished run of each version
            'costs' => collect($this->costs->lines($key))->keyBy('version'),
        ]);
    }

    public function evaluate(string $key, int $version): RedirectResponse
    {
        PromptVersion::get($key, $version);
        EvaluatePrompt::dispatch($key, $version);

        return back()->with('done', "The evaluation of v{$version} is queued. Reload in a few seconds.");
    }

    public function activate(string $key, int $version, #[CurrentUser] User $user): RedirectResponse
    {
        try {
            $this->registry->activate($key, $version, $user->email);
        } catch (PromptRuleBroken $error) {
            return back()->with('refused', $error->getMessage());
        }

        return back()->with('done', "{$key} v{$version} is active.");
    }

    public function costs(Budget $budget): View
    {
        return view('control::costs', ['lines' => $this->costs->lines(), 'budget' => $budget]);
    }
}
