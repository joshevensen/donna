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
        Schema::create('repositories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('owner');
            $table->string('name');
            $table->string('url');
            $table->string('default_branch')->nullable();
            $table->text('description')->nullable();
            $table->boolean('private')->default(false);
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('pushed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['integration_id', 'external_id']);
            $table->index(['owner', 'name']);
        });

        Schema::create('milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->unsignedInteger('number');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('state')->default('open');
            $table->timestamp('due_on')->nullable();
            $table->string('url')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'number']);
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->unsignedInteger('number');
            $table->text('title');
            $table->text('body')->nullable();
            $table->string('state')->default('open');
            $table->string('author')->nullable();
            $table->jsonb('assignees')->default('[]');
            $table->jsonb('labels')->default('[]');
            $table->foreignId('milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'number']);
            $table->index('external_id');
            $table->index(['repository_id', 'state']);
        });

        Schema::create('pull_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->unsignedInteger('number');
            $table->text('title');
            $table->text('body')->nullable();
            $table->string('state')->default('open');
            $table->boolean('draft')->default(false);
            $table->string('author')->nullable();
            $table->string('head_branch')->nullable();
            $table->string('head_sha')->nullable();
            $table->string('base_branch')->nullable();
            $table->jsonb('assignees')->default('[]');
            $table->foreignId('milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('url')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('merged_at')->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'number']);
            $table->index('external_id');
            $table->index(['repository_id', 'state']);
            $table->index(['repository_id', 'head_sha']);
        });

        Schema::create('issue_pull_request', function (Blueprint $table) {
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pull_request_id')->constrained()->cascadeOnDelete();

            $table->primary(['issue_id', 'pull_request_id']);
            $table->index('pull_request_id');
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('commentable');
            $table->string('external_id');
            $table->string('kind');
            $table->string('author')->nullable();
            $table->text('body')->nullable();
            $table->text('path')->nullable();
            $table->unsignedInteger('line')->nullable();
            $table->string('url')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->timestamps();

            $table->unique(['commentable_type', 'commentable_id', 'kind', 'external_id']);
            $table->index(['kind', 'external_id']);
        });

        Schema::create('checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pull_request_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('sha');
            $table->string('name');
            $table->string('status');
            $table->string('conclusion')->nullable();
            $table->text('url')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['pull_request_id', 'external_id']);
            $table->index(['pull_request_id', 'sha']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->text('path');
            $table->string('blob_sha');
            $table->text('body')->nullable();
            $table->unsignedInteger('size_bytes')->default(0);
            $table->string('skipped_reason')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'path']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('checks');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('issue_pull_request');
        Schema::dropIfExists('pull_requests');
        Schema::dropIfExists('issues');
        Schema::dropIfExists('milestones');
        Schema::dropIfExists('repositories');
    }
};
