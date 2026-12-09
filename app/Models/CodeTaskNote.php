<?php

namespace App\Models;

use App\Enums\CodeTaskNoteKind;
use Database\Factories\CodeTaskNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened while Josh wasn't in the chat: to the queue (a PR
 * ready for review, a stall, runs not starting), or, with no Code Task, to
 * the models she runs on (a new one, one being retired). Written by code, in plain
 * words that name what came from outside without quoting it. Donna is given
 * the untold ones with his next message and tells him in her voice; the
 * reply that does is kept on the note.
 */
#[Fillable(['code_task_id', 'kind', 'body', 'told_in_message_id', 'told_at', 'created_at'])]
class CodeTaskNote extends Model
{
    /** @use HasFactory<CodeTaskNoteFactory> */
    use HasFactory;

    public const ?string UPDATED_AT = null;

    /**
     * @return BelongsTo<CodeTask, $this>
     */
    public function codeTask(): BelongsTo
    {
        return $this->belongsTo(CodeTask::class);
    }

    /**
     * @param  Builder<CodeTaskNote>  $query
     */
    #[Scope]
    protected function untold(Builder $query): void
    {
        $query->whereNull('told_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CodeTaskNoteKind::class,
            'told_at' => 'datetime',
        ];
    }
}
