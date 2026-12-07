<?php

use App\Enums\EvalCaseStatus;
use App\Enums\EvalKind;
use App\Enums\EvalSignal;
use App\Enums\EvalVerdict;
use App\Models\EvalCase;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The data model: every reply Josh flagged before Phase 6.2 stays in the set.
it('moves each flagged reply into an active reply case, as Josh judged it', function () {
    $migration = require database_path('migrations/2026_12_07_035934_move_eval_examples_into_eval_cases.php');
    $migration->down();

    $reply = Message::factory()->fromDonna()->create();
    DB::table('eval_examples')->insert(['message_id' => $reply->id, 'rating' => 'bad', 'note' => 'Padded.', 'created_at' => now(), 'updated_at' => now()]);

    $migration->up();

    expect(Schema::hasTable('eval_examples'))->toBeFalse()
        ->and(EvalCase::sole())
        ->kind->toBe(EvalKind::Reply)
        ->status->toBe(EvalCaseStatus::Active)
        ->signal->toBe(EvalSignal::Flagged)
        ->verdict->toBe(EvalVerdict::Bad)
        ->note->toBe('Padded.')
        ->message_id->toBe($reply->id);
});
