<?php

namespace App\Models;

use App\Enums\CodeTaskRisk;
use App\Enums\CodeTaskStatus;
use App\Enums\CodeTaskTier;
use Database\Factories\CodeTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One unit of code work in one repository: specced with Josh in the chat,
 * queued once he says ready, built by a Claude Code run, merged by him.
 * Not a Task: a Task is something Josh has to do.
 *
 * The spec is a File, so every edit is a version. The run's claim (its run
 * ID, session and when) is the latest one only; `fires` counts the fires
 * since then that nothing claimed.
 *
 * Its status only ever changes through `App\Code\Tasks\CodeTasks`, which
 * logs every change through the action service.
 */
#[Fillable([
    'project_id', 'repository_id', 'title', 'tier', 'risk', 'status', 'position', 'spec_file_id',
    'pull_request_id', 'pull_request_number', 'run_id', 'session_id', 'session_url', 'claimed_at', 'claimed_head_sha',
    'reported_ready_at', 'fired_at', 'fires', 'blocked_reason', 'question', 'question_pushed_at',
    'last_activity_at', 'stall_reported_at', 'status_changed_at',
])]
class CodeTask extends Model
{
    /** @use HasFactory<CodeTaskFactory> */
    use HasFactory;

    /** Why a task is blocked, besides a question. */
    public const string STOPPED = 'stopped';

    public const string PULL_REQUEST_CLOSED = 'pr_closed';

    public const string QUESTION = 'question';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'idea',
        'risk' => 'normal',
        'fires' => 0,
    ];

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<Repository, $this>
     */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * @return BelongsTo<File, $this>
     */
    public function specFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'spec_file_id')->withTrashed();
    }

    /**
     * @return BelongsTo<PullRequest, $this>
     */
    public function pullRequest(): BelongsTo
    {
        return $this->belongsTo(PullRequest::class);
    }

    /**
     * The tasks that must be done before this one starts.
     *
     * @return BelongsToMany<CodeTask, $this>
     */
    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'code_task_dependencies', 'code_task_id', 'depends_on_id')->orderBy('code_tasks.id');
    }

    /**
     * The tasks waiting on this one.
     *
     * @return BelongsToMany<CodeTask, $this>
     */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'code_task_dependencies', 'depends_on_id', 'code_task_id')->orderBy('code_tasks.id');
    }

    /**
     * @return HasMany<CodeTaskFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(CodeTaskFile::class)->orderBy('id');
    }

    /**
     * @return HasMany<CodeTaskNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(CodeTaskNote::class);
    }

    /**
     * Not done or dropped.
     *
     * @param  Builder<CodeTask>  $query
     */
    #[Scope]
    protected function unfinished(Builder $query): void
    {
        $query->whereIn('code_tasks.status', CodeTaskStatus::unfinished());
    }

    /**
     * In queue order: by position, then by when it was made.
     *
     * @param  Builder<CodeTask>  $query
     */
    #[Scope]
    protected function inQueueOrder(Builder $query): void
    {
        $query->orderBy('code_tasks.position')->orderBy('code_tasks.id');
    }

    /**
     * What it is called to Josh, and in the PR title: "Task 42".
     */
    public function label(): string
    {
        return "Task {$this->id}";
    }

    /**
     * Whether a run has claimed it since it was last done or dropped: from
     * then until it is, its repository is busy.
     */
    public function isStarted(): bool
    {
        return $this->run_id !== null && ! $this->status->isFinished();
    }

    /**
     * Whether this run ID is the one holding it now.
     */
    public function isHeldBy(?string $runId): bool
    {
        return $runId !== null && $this->run_id !== null && hash_equals($this->run_id, $runId) && $this->status === CodeTaskStatus::Building;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tier' => CodeTaskTier::class,
            'risk' => CodeTaskRisk::class,
            'status' => CodeTaskStatus::class,
            'position' => 'integer',
            'pull_request_number' => 'integer',
            'fires' => 'integer',
            'claimed_at' => 'datetime',
            'reported_ready_at' => 'datetime',
            'fired_at' => 'datetime',
            'question_pushed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'stall_reported_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }
}
