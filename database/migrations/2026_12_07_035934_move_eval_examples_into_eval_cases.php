<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every reply Josh flagged becomes an active reply case, as he judged it.
 * Its request is frozen from the reply's trace by the daily candidate
 * finder, not here: a migration shouldn't lean on code that will change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('eval_examples')->orderBy('id')->each(function (object $example): void {
            DB::table('eval_cases')->insertOrIgnore([
                'kind' => 'reply',
                'status' => 'active',
                'signal' => 'flagged',
                'verdict' => $example->rating,
                'note' => $example->note,
                'message_id' => $example->message_id,
                'reviewed_at' => $example->updated_at,
                'created_at' => $example->created_at,
                'updated_at' => $example->updated_at,
            ]);
        });

        Schema::dropIfExists('eval_examples');
    }

    public function down(): void
    {
        Schema::create('eval_examples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('rating');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        DB::table('eval_cases')->where('signal', 'flagged')->whereIn('verdict', ['good', 'bad'])->orderBy('id')->each(function (object $case): void {
            DB::table('eval_examples')->insert([
                'message_id' => $case->message_id,
                'rating' => $case->verdict,
                'note' => $case->note,
                'created_at' => $case->created_at,
                'updated_at' => $case->updated_at,
            ]);
        });
    }
};
