<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('code_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('repository_id')->constrained();
            $table->string('title');
            $table->string('tier');
            $table->string('risk')->default('normal');
            $table->string('status')->default('idea');
            $table->unsignedInteger('position');
            $table->foreignId('spec_file_id')->nullable()->constrained('files')->nullOnDelete();

            // The pull request the run opened: linked to Donna's synced copy once she has it.
            $table->foreignId('pull_request_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('pull_request_number')->nullable();

            // The latest claim, as the run sent it.
            $table->uuid('run_id')->nullable()->unique();
            $table->string('session_id')->nullable();
            $table->string('session_url', 500)->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->string('claimed_head_sha')->nullable();
            $table->timestamp('reported_ready_at')->nullable();

            // Fires since the last claim, for the scheduler's back-off.
            $table->timestamp('fired_at')->nullable();
            $table->unsignedSmallInteger('fires')->default(0);

            $table->string('blocked_reason')->nullable();
            $table->text('question')->nullable();
            $table->timestamp('question_pushed_at')->nullable();

            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('stall_reported_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'position']);
            $table->index('spec_file_id');
        });

        Schema::create('code_task_dependencies', function (Blueprint $table) {
            $table->foreignId('code_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('code_tasks')->cascadeOnDelete();

            $table->primary(['code_task_id', 'depends_on_id']);
            $table->index('depends_on_id');
        });

        Schema::create('code_task_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('code_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->timestamps();

            $table->unique(['code_task_id', 'file_id']);
        });

        // What happened to the queue that Josh hasn't been told yet: Donna tells him in her next reply.
        Schema::create('code_task_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('code_task_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->text('body');
            $table->foreignId('told_in_message_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->timestamp('told_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('told_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('code_task_notes');
        Schema::dropIfExists('code_task_files');
        Schema::dropIfExists('code_task_dependencies');
        Schema::dropIfExists('code_tasks');
    }
};
