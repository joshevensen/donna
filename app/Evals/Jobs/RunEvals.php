<?php

namespace App\Evals\Jobs;

use App\Enums\EvalKind;
use App\Enums\EvalResultStatus;
use App\Enums\EvalRunStatus;
use App\Evals\Replay;
use App\Evals\Replayer;
use App\Evals\Report;
use App\Evals\Score;
use App\Evals\Scorers\ExtractionScorer;
use App\Evals\Scorers\ReplyScorer;
use App\Evals\Scorers\TaggingScorer;
use App\Models\EvalCase;
use App\Models\EvalResult;
use App\Models\EvalRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Works through a run one replay at a time, on its own `evals` queue so a
 * run never holds up a reply. Each job replays and scores one case on one
 * model (one day's extraction for its cases together), saves the result,
 * and queues the next; the last one posts the report. A call that fails
 * fails its result and the run goes on: the table counts failures.
 */
class RunEvals implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public EvalRun $run)
    {
        $this->onQueue('evals');
    }

    public function handle(Replayer $replayer, ReplyScorer $replies, TaggingScorer $tagging, ExtractionScorer $extraction, Report $report): void
    {
        if ($this->run->status !== EvalRunStatus::Running) {
            return;
        }

        $next = $this->next();

        if ($next === null) {
            $report->finish($this->run);

            return;
        }

        [$kind, $model, $cases] = $next;

        // Written before the call, so a job cut off mid-replay leaves a failure, not a gap.
        $results = $cases->mapWithKeys(fn (EvalCase $case): array => [$case->id => EvalResult::create([
            'eval_run_id' => $this->run->id,
            'eval_case_id' => $case->id,
            'model' => $model,
            'status' => EvalResultStatus::Failed,
            'error' => 'The replay did not finish.',
        ])]);

        try {
            match ($kind) {
                EvalKind::Reply => $this->reply($cases->sole(), $model, $results->sole(), $replayer, $replies),
                EvalKind::Tagging => $this->tagging($cases->sole(), $model, $results->sole(), $replayer, $tagging),
                EvalKind::Extraction => $this->extraction($cases, $model, $results, $replayer, $extraction),
            };
        } catch (Throwable $exception) {
            $results->each->update(['error' => mb_substr($exception->getMessage(), 0, 2000)]);
        }

        self::dispatch($this->run);
    }

    /**
     * A replay that fails is caught above, so this is something worse: the
     * run stops there, and Josh is told rather than left waiting for a table.
     */
    public function failed(?Throwable $exception): void
    {
        app(Report::class)->stopped($this->run, $exception);
    }

    private function reply(EvalCase $case, string $model, EvalResult $result, Replayer $replayer, ReplyScorer $scorer): void
    {
        $first = $replayer->replay($case->request('first'), $model, $this->run);
        $last = null;
        $lastError = null;

        if ($case->hasTwoSteps()) {
            // The stored last step carries the original model's earlier turns; a model that
            // won't take them keeps its first-step score alone.
            try {
                $last = $replayer->replay($case->request('last'), $model, $this->run);
            } catch (Throwable $exception) {
                $lastError = mb_substr($exception->getMessage(), 0, 500);
            }
        }

        $answer = $last ?? $first;

        $this->complete($result, $scorer->score($case, $this->run, $first, $last, $lastError), [
            'output' => $answer->output(),
            'tool_calls' => $first->toolCalls,
            'usd' => bcadd($first->cost->usd, $last?->cost->usd ?? '0', 6),
            'cost_id' => $first->cost->id,
        ]);
    }

    private function tagging(EvalCase $case, string $model, EvalResult $result, Replayer $replayer, TaggingScorer $scorer): void
    {
        $replay = $replayer->replay($case->request('request'), $model, $this->run);

        $this->complete($result, $scorer->score($case, $replay), $this->spent($replay));
    }

    /**
     * @param  Collection<int, EvalCase>  $cases
     * @param  \Illuminate\Support\Collection<int, EvalResult>  $results
     */
    private function extraction(Collection $cases, string $model, \Illuminate\Support\Collection $results, Replayer $replayer, ExtractionScorer $scorer): void
    {
        $replay = $replayer->replay($cases->first()->request('request'), $model, $this->run);
        $scores = $scorer->score($cases, $this->run, $replay);
        $share = bcdiv($replay->cost->usd, (string) $cases->count(), 6);

        foreach ($results as $caseId => $result) {
            $this->complete($result, $scores[$caseId], [...$this->spent($replay), 'usd' => $share]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function complete(EvalResult $result, Score $score, array $attributes): void
    {
        $result->update([
            ...$attributes,
            'status' => EvalResultStatus::Complete,
            'error' => null,
            'score' => $score->score,
            'checks' => $score->checks ?: null,
            'judge_score' => $score->judgeScore,
            'judge_reason' => $score->judgeReason,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function spent(Replay $replay): array
    {
        return ['output' => $replay->output(), 'tool_calls' => $replay->toolCalls, 'usd' => $replay->cost->usd, 'cost_id' => $replay->cost->id];
    }

    /**
     * The next case and model with no result yet: its kind, the model, and
     * the cases replayed together (one, or one day's extraction).
     *
     * @return array{0: EvalKind, 1: string, 2: Collection<int, EvalCase>}|null
     */
    private function next(): ?array
    {
        $done = $this->run->results()->get(['eval_case_id', 'model'])
            ->map(fn (EvalResult $result): string => "{$result->eval_case_id}:{$result->model}")
            ->flip();

        $cases = EvalCase::query()->whereKey($this->run->case_ids ?? [])->orderBy('id')->get();

        foreach ($this->run->kinds() as $kind) {
            foreach ($this->run->modelsFor($kind) as $model) {
                $waiting = $cases
                    ->where('kind', $kind)
                    ->reject(fn (EvalCase $case): bool => $done->has("{$case->id}:{$model}"));

                $first = $waiting->first();

                if ($first === null) {
                    continue;
                }

                $together = $kind === EvalKind::Extraction && $first->request_hash !== null
                    ? $waiting->where('request_hash', $first->request_hash)->values()
                    : new Collection([$first]);

                return [$kind, $model, $together];
            }
        }

        return null;
    }
}
