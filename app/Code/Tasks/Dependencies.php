<?php

namespace App\Code\Tasks;

use App\Models\CodeTask;
use Illuminate\Support\Facades\DB;

/**
 * Which Code Tasks wait on which. Dependencies never form a cycle: one that
 * would is refused when it is added, so the queue never waits forever.
 */
class Dependencies
{
    /**
     * Make `$task` wait on `$on`. A sentence when it is refused, null when it was added (or already there).
     */
    public function add(CodeTask $task, CodeTask $on): ?string
    {
        if ($task->is($on)) {
            return "{$task->label()} can't depend on itself.";
        }

        // Serialized, so two additions can't each pass the check and close a loop together.
        DB::select('select pg_advisory_xact_lock(?)', [crc32('donna:code-task-dependencies')]);

        if ($this->reaches($on, $task)) {
            return "{$task->label()} can't depend on {$on->label()}: {$on->label()} already waits on {$task->label()}, so neither could ever start.";
        }

        DB::table('code_task_dependencies')->insertOrIgnore(['code_task_id' => $task->id, 'depends_on_id' => $on->id]);

        return null;
    }

    public function remove(CodeTask $task, CodeTask $on): void
    {
        DB::table('code_task_dependencies')->where(['code_task_id' => $task->id, 'depends_on_id' => $on->id])->delete();
    }

    /**
     * Whether `$from` waits on `$to`, directly or through others.
     */
    private function reaches(CodeTask $from, CodeTask $to): bool
    {
        return DB::selectOne(<<<'SQL'
            with recursive reach(id) as (
                select depends_on_id from code_task_dependencies where code_task_id = ?
                union
                select d.depends_on_id from code_task_dependencies d join reach r on d.code_task_id = r.id
            )
            select exists(select 1 from reach where id = ?) as found
            SQL, [$from->id, $to->id])->found;
    }
}
