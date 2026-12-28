<?php

declare(strict_types=1);

namespace Crema\ControlDesk;

use Crema\ControlDesk\Ai\AiProvider;
use Crema\ControlDesk\Ai\AnthropicProvider;
use Crema\ControlDesk\Ai\OllamaProvider;
use Crema\ControlDesk\Ai\RecordedProvider;
use Crema\ControlDesk\Contracts\RuntimePrompts;
use Crema\ControlDesk\Costs\Budget;
use Crema\ControlDesk\Costs\PriceList;
use Crema\ControlDesk\Incidents\IncidentDesk;
use Crema\ControlDesk\Prompts\CheckedRuntimePrompts;
use Crema\ControlDesk\Prompts\PromptLibrary;
use Crema\ControlDesk\Reconciliation\Comparison;
use Crema\ControlDesk\Reconciliation\Reconciler;
use Crema\ControlDesk\Reconciliation\RunReconciliation;
use Crema\ErpIntegration\Contracts\ExportStopped;
use Crema\Ordering\Contracts\UnexpectedPayment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

final class ControlDeskServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(RuntimePrompts::class, CheckedRuntimePrompts::class);
        $this->app->bind(AiProvider::class, $this->provider(...));
        $this->app->when(PriceList::class)->needs('$prices')->giveConfig('crema.ai.prices');
        $this->app->when(Budget::class)->needs('$limit')->giveConfig('crema.ai.monthly_budget');
        $this->app->when(PromptLibrary::class)->needs('$promptsPath')->give(base_path('prompts'));
        $this->app->when(PromptLibrary::class)->needs('$evaluationsPath')->give(base_path('evaluations'));
        $this->app->when(Comparison::class)->needs('$missingAfterMinutes')->giveConfig('crema.reconciliation.missing_after_minutes');
        $this->app->when(Reconciler::class)->needs('$lookBackDays')->giveConfig('crema.reconciliation.look_back_days');
        $this->app->when(Reconciler::class)->needs('$skipTouchedWithinMinutes')->giveConfig('crema.reconciliation.skip_touched_within_minutes');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/views', 'control');
        Route::middleware(['web', 'auth'])->prefix('control')->group(__DIR__.'/routes.php');

        Event::listen(ExportStopped::class, [IncidentDesk::class, 'whenExportStopped']);
        Event::listen(UnexpectedPayment::class, [IncidentDesk::class, 'whenPaymentIsUnexpected']);

        $this->commands([
            Commands\ReconcileRun::class, Commands\PromptsImport::class, Commands\PromptsEvaluate::class,
            Commands\PromptsLive::class, Commands\InspectPatch::class,
        ]);
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new RunReconciliation)->everyFifteenMinutes();
        });
    }

    private function provider(): AiProvider
    {
        $config = config();
        $model = $config->get('crema.ai.model');
        $model = is_string($model) ? $model : null;
        $timeout = $config->integer('crema.ai.timeout_seconds');
        $maxTokens = $config->integer('crema.ai.max_output_tokens');
        $key = $config->get('crema.ai.anthropic_key');

        return match ($config->string('crema.ai.provider')) {
            'recorded' => new RecordedProvider(base_path('evaluations')),
            'ollama' => new OllamaProvider(
                $this->app->make(Factory::class), $config->string('crema.ai.ollama_url'),
                $model ?? throw new InvalidArgumentException('Set AI_MODEL to a model that Ollama has pulled.'), $timeout, $maxTokens,
            ),
            'anthropic' => new AnthropicProvider(
                AnthropicProvider::client(
                    is_string($key) ? $key : throw new InvalidArgumentException('Set ANTHROPIC_API_KEY to use the anthropic provider.'), $timeout,
                ),
                $model ?? 'claude-opus-5-6', $maxTokens,
            ),
            default => throw new InvalidArgumentException('AI_PROVIDER must be recorded, ollama or anthropic.'),
        };
    }
}
