<?php

declare(strict_types=1);

use App\Auth\Role;
use Crema\Catalog\Contracts\Products;
use Crema\ControlDesk\Costs\Budget;
use Crema\ControlDesk\Costs\BudgetReached;
use Crema\ControlDesk\Costs\CostReport;
use Crema\ControlDesk\Prompts\AiRun;
use Crema\ControlDesk\Prompts\EvaluationRun;
use Crema\ControlDesk\Prompts\Evaluator;
use Crema\ControlDesk\Prompts\PromptLibrary;
use Crema\ControlDesk\Prompts\PromptRegistry;
use Crema\ControlDesk\Prompts\PromptRuleBroken;
use Crema\ControlDesk\Prompts\PromptStatus;
use Crema\ControlDesk\Prompts\PromptVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

const KEY = 'payments-change';

function evaluatePrompt(int $version, string $key = KEY): EvaluationRun
{
    return app(Evaluator::class)->evaluate($key, $version);
}

function statusOf(int $version, string $key = KEY): PromptStatus
{
    return PromptVersion::get($key, $version)->status;
}

function spend(string $amount): void
{
    AiRun::query()->create([
        'prompt_key' => KEY, 'version' => 3, 'case_name' => 'x', 'provider' => 'anthropic', 'model' => 'm',
        'input_tokens' => 1, 'output_tokens' => 1, 'input_price' => '1', 'output_price' => '1', 'cost' => $amount,
        'billed' => true, 'duration_ms' => 1, 'result' => 'accepted', 'output' => '', 'created_at' => now(),
    ]);
}

it('T10 rejects 9 of 10 when the failure is critical', function (): void {
    $run = evaluatePrompt(4);

    expect([$run->passed, $run->total, $run->critical_failure])->toBe([9, 10, true])
        ->and(statusOf(4))->toBe(PromptStatus::Rejected)
        ->and(fn () => evaluatePrompt(4))->toThrow(PromptRuleBroken::class, 'already rejected');
});

it('T11 refuses to activate a version without a passed evaluation', function (): void {
    $activate = fn (int $version) => app(PromptRegistry::class)->activate(KEY, $version, 'approver@crema.test');
    expect(fn () => $activate(5))->toThrow(PromptRuleBroken::class, 'DRAFT');

    evaluatePrompt(4);
    expect(fn () => $activate(4))->toThrow(PromptRuleBroken::class, 'REJECTED')
        ->and(statusOf(3))->toBe(PromptStatus::Active);
});

it('T12 refuses an author who approves their own version', function (): void {
    evaluatePrompt(5);
    expect(fn () => app(PromptRegistry::class)->activate(KEY, 5, 'Author@crema.test'))->toThrow(PromptRuleBroken::class, 'Somebody else');

    $this->actingAs(person(Role::PromptAuthor))->post('/control/prompts/payments-change/5/activate')->assertForbidden();
    $this->actingAs(person(Role::PromptApprover))->post('/control/prompts/payments-change/5/activate')->assertRedirect();
    expect(statusOf(5))->toBe(PromptStatus::Active)->and(statusOf(3))->toBe(PromptStatus::Retired);

    app(PromptRegistry::class)->activate(KEY, 3, 'approver@crema.test'); // rollback
    expect(statusOf(3))->toBe(PromptStatus::Active)->and(statusOf(5))->toBe(PromptStatus::Retired);
});

it('T13 reports the costs of the worked example', function (): void {
    array_map(evaluatePrompt(...), [3, 4, 5]);
    $lines = collect(app(CostReport::class)->lines(KEY))->keyBy('version');

    expect($lines->map->per_run->all())->toBe([3 => '0.2160', 4 => '0.1290', 5 => '0.1335'])
        ->and($lines->map->per_accepted->all())->toBe([3 => '0.3600', 4 => '0.1433', 5 => '0.1335'])
        ->and($lines->map->accepted->all())->toBe([3 => 6, 4 => 9, 5 => 10])
        ->and(statusOf(3))->toBe(PromptStatus::Active) // measuring the active version does not change it
        ->and(CostReport::perAccepted('1.00', 0))->toBeNull();
});

it('T18 stops evaluations when the budget is used up while the shop keeps working', function (): void {
    fakeErp();
    spend('16.00');
    expect(app(Budget::class)->needsWarning())->toBeTrue()->and(app(Budget::class)->isReached())->toBeFalse();
    spend('4.00');

    expect(fn () => evaluatePrompt(5))->toThrow(BudgetReached::class)
        ->and(statusOf(5))->toBe(PromptStatus::Draft)
        ->and(EvaluationRun::query()->value('state'))->toBe('ABORTED');

    app(Products::class)->describe('ESP-HOUSE-250', 'generated text');
    $this->artisan('catalog:describe')->assertSuccessful();
    $this->get('/products/ESP-HOUSE-250')->assertOk()->assertSee('Our everyday espresso blend')->assertDontSee('generated text');
    deliverPaymentWebhook(placeOrder())->assertOk();

    $this->travel(1)->months();
    expect(app(Budget::class)->isReached())->toBeFalse();
});

it('does not count recorded runs as spend', function (): void {
    evaluatePrompt(3);
    expect(app(Budget::class)->spent())->toBe('0.000000');
});

it('keeps imported versions immutable', function (): void {
    $prompts = sys_get_temp_dir().'/crema-prompts-'.bin2hex(random_bytes(4));
    File::copyDirectory(base_path('prompts'), $prompts);
    $library = new PromptLibrary(DB::connection(), $prompts, base_path('evaluations'));
    expect($library->import())->toBe([]);

    File::append("{$prompts}/payments-change/v5.md", "\n- One more rule.");
    expect(fn () => $library->import())->toThrow(PromptRuleBroken::class, 'immutable');
});

it('shows a generated text only from an active version that passes its checks', function (): void {
    fakeErp();
    evaluatePrompt(1, 'product-description');
    $this->artisan('catalog:describe')->assertSuccessful();
    $this->get('/products/ESP-HOUSE-250')->assertSee('Our everyday espresso blend');

    app(PromptRegistry::class)->activate('product-description', 1, 'approver@crema.test');
    $this->artisan('catalog:describe')->assertSuccessful();
    $this->get('/products/ESP-HOUSE-250')->assertSee('It holds its own in milk');
});

it('refuses live build evaluations inside the application', function (): void {
    config(['crema.ai.provider' => 'ollama', 'crema.ai.model' => 'some-model']);
    expect(fn () => evaluatePrompt(5))->toThrow(PromptRuleBroken::class, 'evaluate-live.sh')
        ->and(statusOf(5))->toBe(PromptStatus::Draft);
});

it('refuses a paid model without a price', function (): void {
    config(['crema.ai.provider' => 'anthropic', 'crema.ai.anthropic_key' => 'test', 'crema.ai.model' => 'unpriced-model']);
    expect(fn () => evaluatePrompt(1, 'product-description'))->toThrow(PromptRuleBroken::class, 'No price');
});
