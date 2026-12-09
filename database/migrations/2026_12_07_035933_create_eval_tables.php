<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eval_cases', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('status');
            $table->string('signal');
            $table->string('verdict')->nullable();
            $table->text('note')->nullable();
            // What it came from: an exchange (its reply for a reply case, Josh's message for tagging) or a Fact.
            $table->foreignId('message_id')->nullable()->constrained()->cascadeOnDelete();
            // Forgetting a fact forgets the case about it.
            $table->foreignId('fact_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('original_model')->nullable();
            $table->jsonb('original_output')->nullable();
            // The accepted answer when the original wasn't it: topics for tagging.
            $table->jsonb('expected')->nullable();
            $table->jsonb('requests')->nullable();
            // Shared by every extraction case cut from the same day's request, so it is replayed once.
            $table->string('request_hash', 64)->nullable()->index();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->boolean('replayable')->default(true);
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'kind']);
            $table->unique(['kind', 'message_id']);
            $table->unique(['kind', 'fact_id']);
        });

        Schema::create('eval_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->string('status');
            // The models replayed, by task kind: {"tagging": ["claude-haiku-5-5"], ...}.
            $table->jsonb('models');
            $table->string('judge');
            // Only these cases, when the run was asked for with some.
            $table->jsonb('case_ids')->nullable();
            $table->decimal('estimated_usd', 12, 6)->nullable();
            $table->decimal('usd', 12, 6)->default(0);
            $table->jsonb('summary')->nullable();
            $table->foreignId('action_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('report_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('eval_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('eval_case_id')->constrained()->cascadeOnDelete();
            $table->string('model');
            $table->string('status');
            $table->jsonb('output')->nullable();
            $table->jsonb('tool_calls')->nullable();
            $table->jsonb('checks')->nullable();
            $table->decimal('score', 5, 4)->nullable();
            $table->decimal('judge_score', 5, 4)->nullable();
            $table->text('judge_reason')->nullable();
            $table->text('error')->nullable();
            $table->decimal('usd', 12, 6)->default(0);
            $table->foreignId('cost_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['eval_run_id', 'eval_case_id', 'model']);
            $table->index(['eval_case_id', 'model']);
        });

        Schema::create('eval_pairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eval_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('eval_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('a_result_id')->constrained('eval_results')->cascadeOnDelete();
            $table->foreignId('b_result_id')->constrained('eval_results')->cascadeOnDelete();
            // Which side is this run's output. Drawn at random, and never shown.
            $table->string('current_side', 1);
            $table->string('choice')->nullable();
            $table->timestamp('chosen_at')->nullable();
            $table->timestamps();

            $table->index(['choice', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eval_pairs');
        Schema::dropIfExists('eval_results');
        Schema::dropIfExists('eval_runs');
        Schema::dropIfExists('eval_cases');
    }
};
