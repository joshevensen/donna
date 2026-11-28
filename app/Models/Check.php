<?php

namespace App\Models;

use App\Enums\CheckStatus;
use Database\Factories\CheckFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check run or commit status on one commit of a pull request. Rows are
 * kept per commit, so an old commit's failure stays an old commit's failure.
 */
#[Fillable([
    'pull_request_id', 'external_id', 'sha', 'name', 'status', 'conclusion', 'url', 'started_at', 'completed_at',
])]
class Check extends Model
{
    /** @use HasFactory<CheckFactory> */
    use HasFactory;

    /**
     * Conclusions that mean the check did its job and found nothing wrong.
     */
    private const array FINE = ['success', 'neutral', 'skipped'];

    /**
     * @return BelongsTo<PullRequest, $this>
     */
    public function pullRequest(): BelongsTo
    {
        return $this->belongsTo(PullRequest::class);
    }

    public function isRunning(): bool
    {
        return $this->status !== CheckStatus::Completed;
    }

    public function hasFailed(): bool
    {
        return ! $this->isRunning() && ! in_array($this->conclusion, self::FINE, true);
    }

    /**
     * What happened to it, in one word: passed, failed, running or skipped.
     */
    public function state(): string
    {
        return match (true) {
            $this->isRunning() => 'running',
            $this->conclusion === 'success' => 'passed',
            $this->hasFailed() => 'failed',
            default => 'skipped',
        };
    }

    /**
     * How long it ran, when both ends are known.
     */
    public function seconds(): ?int
    {
        return $this->started_at !== null && $this->completed_at !== null
            ? max(0, (int) $this->started_at->diffInSeconds($this->completed_at))
            : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CheckStatus::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
