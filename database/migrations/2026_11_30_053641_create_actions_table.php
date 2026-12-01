<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The permanent log of everything Donna changes, and the queue of what waits for Josh's tap.
        Schema::create('actions', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('tier');
            $table->string('status')->default('pending');
            // The repo it is about, and the repo whose trust it is judged under.
            $table->foreignId('repository_id')->nullable()->constrained()->nullOnDelete();
            $table->string('summary', 500);
            $table->jsonb('payload');
            $table->string('payload_hash', 64);
            $table->jsonb('result')->nullable();
            $table->string('error', 500)->nullable();
            // The reply it happened in.
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation_hash', 64)->nullable();
            $table->boolean('autonomous')->default(false);
            $table->boolean('read_outside_text')->default(false);
            $table->unsignedBigInteger('trust_grant_id')->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('actions')->nullOnDelete();
            $table->timestamp('proposed_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
            $table->index(['message_id', 'id']);
            $table->index(['type', 'repository_id', 'id']);
        });

        Schema::create('trust_grants', function (Blueprint $table) {
            $table->id();
            $table->string('action_type');
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->string('state')->default('offered');
            $table->timestamp('offered_at')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('grant_action_id')->nullable()->constrained('actions')->nullOnDelete();
            $table->timestamps();

            $table->index(['action_type', 'repository_id']);
        });

        // At most one live row per type and repo: what was declined or taken back stays as history.
        DB::statement("create unique index trust_grants_live_unique on trust_grants (action_type, repository_id) where state in ('offered', 'granted')");

        Schema::table('actions', function (Blueprint $table) {
            $table->foreign('trust_grant_id')->references('id')->on('trust_grants')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('actions', function (Blueprint $table) {
            $table->dropForeign(['trust_grant_id']);
        });

        Schema::dropIfExists('trust_grants');
        Schema::dropIfExists('actions');
    }
};
