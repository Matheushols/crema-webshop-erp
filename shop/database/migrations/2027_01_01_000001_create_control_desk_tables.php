<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompts', function (Blueprint $table): void {
            $table->string('key', 60)->primary();
            $table->string('kind', 10);
            $table->string('title');
            $table->decimal('pass_score', 4, 2);
            $table->integer('active_version')->nullable();
        });

        Schema::create('prompt_versions', function (Blueprint $table): void {
            $table->string('prompt_key', 60);
            $table->foreign('prompt_key')->references('key')->on('prompts');
            $table->integer('version');
            $table->text('body');
            $table->json('variables');
            $table->string('status', 20);
            $table->string('author');
            $table->text('reason');
            $table->string('activated_by')->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->primary(['prompt_key', 'version']);
        });

        Schema::create('evaluation_cases', function (Blueprint $table): void {
            $table->string('prompt_key', 60);
            $table->foreign('prompt_key')->references('key')->on('prompts');
            $table->string('name', 100);
            $table->boolean('critical');
            $table->json('variables');
            $table->json('checks');
            $table->integer('position');
            $table->primary(['prompt_key', 'name']);
        });

        Schema::create('evaluation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('prompt_key', 60);
            $table->integer('version');
            $table->foreign(['prompt_key', 'version'])->references(['prompt_key', 'version'])->on('prompt_versions');
            $table->string('state', 20);
            $table->integer('passed')->default(0);
            $table->integer('total')->default(0);
            $table->boolean('critical_failure')->default(false);
            $table->decimal('cost', 12, 6)->default(0);
            $table->timestampTz('started_at');
        });

        Schema::create('ai_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('evaluation_run_id')->nullable()->constrained('evaluation_runs');
            $table->string('prompt_key', 60);
            $table->integer('version');
            $table->foreign(['prompt_key', 'version'])->references(['prompt_key', 'version'])->on('prompt_versions');
            $table->string('case_name', 100);
            $table->string('provider', 20);
            $table->string('model', 80);
            $table->integer('input_tokens');
            $table->integer('output_tokens');
            // The prices of the day, so old reports stay correct when prices change.
            $table->decimal('input_price', 12, 4);
            $table->decimal('output_price', 12, 4);
            $table->decimal('cost', 12, 6);
            $table->boolean('billed');
            $table->integer('duration_ms');
            $table->string('result', 20);
            $table->text('detail')->nullable();
            $table->text('output');
            $table->timestampTz('created_at')->index();
            $table->unique(['evaluation_run_id', 'case_name']);
        });

        Schema::create('reconciliation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestampTz('started_at');
            $table->integer('orders_checked')->default(0);
            $table->integer('differences')->default(0);
            $table->text('error')->nullable();
        });

        Schema::create('discrepancies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Null when the difference was found outside a comparison, such as a payment that came too late.
            $table->foreignUuid('run_id')->nullable()->constrained('reconciliation_runs');
            $table->string('type', 30);
            $table->string('reference', 40);
            $table->json('evidence');
        });

        Schema::create('incidents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('discrepancy_id')->constrained('discrepancies');
            // "type:reference" while open: the same difference never opens two incidents.
            $table->string('open_key', 80)->nullable()->unique();
            $table->string('severity', 10);
            $table->string('status', 10)->index();
            $table->string('approved_by')->nullable();
            $table->text('resolution')->nullable();
            $table->timestampTz('opened_at');
            $table->timestampTz('resolved_at')->nullable();
        });

        Schema::create('incident_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->timestampTz('at');
            $table->string('actor');
            $table->string('action', 40);
            $table->text('detail');
        });
    }

    public function down(): void
    {
        foreach (['incident_events', 'incidents', 'discrepancies', 'reconciliation_runs', 'ai_runs', 'evaluation_runs', 'evaluation_cases', 'prompt_versions', 'prompts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
