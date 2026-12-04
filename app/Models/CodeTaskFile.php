<?php

namespace App\Models;

use App\Enums\CodeTaskFileKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A File attached to a Code Task: a mockup page, a screenshot of it, the
 * note sent with them, or a screenshot of what the run built.
 */
#[Fillable(['code_task_id', 'file_id', 'kind'])]
class CodeTaskFile extends Model
{
    /**
     * @return BelongsTo<CodeTask, $this>
     */
    public function codeTask(): BelongsTo
    {
        return $this->belongsTo(CodeTask::class);
    }

    /**
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class)->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CodeTaskFileKind::class,
        ];
    }
}
