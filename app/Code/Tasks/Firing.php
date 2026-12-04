<?php

namespace App\Code\Tasks;

use App\Enums\CodeTaskNoteKind;
use App\Integrations\ClaudeCode\ClaudeCode;
use App\Integrations\ClaudeCode\FireFailed;
use App\Models\CodeTask;
use App\Models\Integration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Starts code runs. A fire starts a full Claude Code session, so one goes
 * out only for a task a run could take now, and only while fewer runs are
 * going than `donna.code.runs` (building, plus fires nothing has claimed
 * yet). The hinted task gets `fired_at`.
 *
 * Called when Josh marks a task ready or says go, when a repository comes
 * free, and every 15 minutes by the scheduler, which fires again for a task
 * nothing claimed: after `fires_before_backoff` unclaimed fires, only every
 * `backoff_minutes`, and Josh is told once that runs aren't starting.
 */
class Firing
{
    private const string NOT_STARTING_TOLD = 'runs_not_starting_told_at';

    public function __construct(private Queue $queue, private CodeTasks $tasks, private ClaudeCode $claudeCode) {}

    public function fire(): void
    {
        $integration = $this->claudeCode->integration();

        if ($integration === null) {
            return;
        }

        // One firer at a time, so two can't both see the same free slot.
        DB::transaction(function () use ($integration): void {
            DB::select('select pg_advisory_xact_lock(?)', [crc32('donna:code-firing')]);

            foreach ($this->due() as $task) {
                if (! $this->fireFor($integration, $task)) {
                    return;
                }
            }
        });
    }

    /**
     * A run claimed a task: fires work again, and a later failure is news again.
     */
    public function runsStarted(): void
    {
        $integration = Integration::claudeCode();

        if (isset($integration?->settings[self::NOT_STARTING_TOLD])) {
            $integration->changeSettings(function (array $settings): array {
                unset($settings[self::NOT_STARTING_TOLD]);

                return $settings;
            });
        }
    }

    /**
     * The tasks to fire for now, in queue order: at most one per free
     * repository, none for a repository a fire is already on its way to, and
     * no more than the runs left.
     *
     * @return Collection<int, CodeTask>
     */
    private function due(): Collection
    {
        $room = config('donna.code.runs') - $this->queue->runsGoing();

        if ($room <= 0) {
            return collect();
        }

        $onTheirWay = $this->queue->firedAndUnclaimed()->pluck('repository_id')->all();

        return $this->queue->eligible()
            ->reject(fn (CodeTask $task): bool => in_array($task->repository_id, $onTheirWay, true))
            ->unique('repository_id')
            ->filter(fn (CodeTask $task): bool => $this->isDue($task))
            ->take($room)
            ->values();
    }

    /**
     * Never fired, or fired and not claimed: again after `unclaimed_minutes`,
     * and after `fires_before_backoff` of those only every `backoff_minutes`.
     */
    private function isDue(CodeTask $task): bool
    {
        if ($task->fired_at === null) {
            return true;
        }

        $wait = $task->fires >= config('donna.code.fires_before_backoff')
            ? config('donna.code.backoff_minutes')
            : config('donna.code.unclaimed_minutes');

        return $task->fired_at->lte(now()->subMinutes($wait));
    }

    /**
     * Fire one run with this task as its hint. Returns false when the fire
     * failed, so no more are sent this time.
     */
    private function fireFor(Integration $integration, CodeTask $task): bool
    {
        $failure = null;

        try {
            $this->claudeCode->fire($integration, (string) $task->id);
        } catch (FireFailed $exception) {
            $failure = $exception->getMessage();
        }

        // A failed fire counts too: a run that never starts is the same to the queue.
        $task->update(['fired_at' => now(), 'fires' => $task->fires + 1]);

        $failure === null ? $integration->markHealthy('fire') : $integration->markFailing('fire', $failure);
        $integration->changeSettings(fn (array $settings): array => [...$settings, 'last_fired_at' => now()->toIso8601ZuluString()]);

        if ($task->fires >= config('donna.code.fires_before_backoff')) {
            $this->notStarting($integration->refresh(), $task);
        }

        return $failure === null;
    }

    /**
     * Tell Josh once that runs aren't starting, until one does again.
     */
    private function notStarting(Integration $integration, CodeTask $task): void
    {
        if (isset($integration->settings[self::NOT_STARTING_TOLD])) {
            return;
        }

        $integration->changeSettings(fn (array $settings): array => [...$settings, self::NOT_STARTING_TOLD => now()->toIso8601ZuluString()]);

        $this->tasks->note(null, CodeTaskNoteKind::RunsNotStarting, "Code runs aren't starting: {$task->label()} \"{$task->title}\" was fired {$task->fires} times and no run claimed it. "
            .($integration->last_error !== null ? "The last fire failed: {$integration->last_error}. " : 'The fires were accepted, so the runs may be failing to start, or the usage window may be spent. ')
            .'Donna keeps firing hourly. Tell Josh once: `php artisan donna:claude-code --status` on the server, and code-runs.md, show what to check.');
    }
}
