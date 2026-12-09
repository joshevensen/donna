<?php

namespace App\Evals;

use App\Enums\EvalKind;
use App\Enums\EvalResultStatus;
use App\Enums\EvalRunKind;
use App\Enums\EvalRunStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageSource;
use App\Enums\MessageStatus;
use App\Evals\Events\EvalRunFinished;
use App\Models\EvalPair;
use App\Models\EvalResult;
use App\Models\EvalRun;
use App\Models\Message;
use App\Models\Person;
use App\Notifications\EvalsDropped;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Ends a run: works out its table from the results, posts it into the chat
 * as a bordered message from Donna, and pushes only when the weekly run
 * dropped past the threshold. All of it is code and a template; no model
 * writes the report.
 */
class Report
{
    public function __construct(private JudgeAgreement $agreement, private PairPicker $pairs) {}

    public function finish(EvalRun $run): void
    {
        $rows = $this->rows($run);

        $run->update([
            'status' => EvalRunStatus::Complete,
            'summary' => $rows,
            'usd' => $run->costs()->sum('usd'),
            'finished_at' => now(),
        ]);

        $this->pairs->pick($run);

        $message = $this->post($run, $this->body($run, $rows));

        EvalRunFinished::dispatch($run);

        $dropped = collect($rows)->where('dropped', true);

        if ($run->kind === EvalRunKind::Weekly && $dropped->isNotEmpty()) {
            $user = Person::josh()->user;

            rescue(fn () => $user?->notify(new EvalsDropped($message, $dropped->map(fn (array $row): string => self::label($row))->all())));
        }
    }

    /**
     * Something past a failed replay stopped the run.
     */
    public function stopped(EvalRun $run, ?Throwable $exception): void
    {
        $run->refresh();

        if ($run->status !== EvalRunStatus::Running) {
            return;
        }

        $run->update(['status' => EvalRunStatus::Failed, 'usd' => $run->costs()->sum('usd'), 'finished_at' => now()]);

        $this->post($run, sprintf(
            'The eval run stopped partway (run %d, $%s spent): %s',
            $run->id,
            number_format((float) $run->usd, 2),
            $exception?->getMessage() ?: 'no reason given.',
        ));
    }

    /**
     * One row per kind and model: the mean score of what completed, against
     * the last finished run that scored the same kind on the same model.
     *
     * @return list<array{kind: string, model: string, score: float|null, previous: float|null, usd: string, cases: int, failures: int, dropped: bool}>
     */
    public function rows(EvalRun $run): array
    {
        $results = $run->results()->with('case:id,kind')->get();
        $previous = EvalRun::query()
            ->where('status', EvalRunStatus::Complete)
            ->where('id', '<', $run->id)
            ->latest('id')
            ->get(['id', 'summary']);

        $rows = [];

        foreach ($run->kinds() as $kind) {
            foreach ($run->modelsFor($kind) as $model) {
                $mine = $results->filter(fn (EvalResult $result): bool => $result->case?->kind === $kind && $result->model === $model);
                $complete = $mine->where('status', EvalResultStatus::Complete);
                $score = $complete->isEmpty() ? null : round($complete->avg('score'), 4);
                $before = $this->previousScore($previous, $kind, $model);

                $rows[] = [
                    'kind' => $kind->value,
                    'model' => $model,
                    'score' => $score,
                    'previous' => $before,
                    'usd' => number_format((float) $mine->sum(fn (EvalResult $result): float => (float) $result->usd), 6, '.', ''),
                    'cases' => $mine->count(),
                    'failures' => $mine->where('status', EvalResultStatus::Failed)->count(),
                    'dropped' => $score !== null && $before !== null && $before > 0
                        && ($before - $score) / $before > config('donna.evals.drop_threshold'),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, EvalRun>  $runs
     */
    private function previousScore(Collection $runs, EvalKind $kind, string $model): ?float
    {
        foreach ($runs as $run) {
            $row = collect($run->summary ?? [])->first(fn (array $row): bool => $row['kind'] === $kind->value && $row['model'] === $model);

            if ($row !== null && $row['score'] !== null) {
                return (float) $row['score'];
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function body(EvalRun $run, array $rows): string
    {
        $title = $run->kind === EvalRunKind::Weekly ? 'Weekly eval run' : 'Eval comparison';

        $lines = [
            "**{$title}** (run {$run->id})",
            '',
            '| Kind | Model | Score | vs last run | Cost | Cases | Failures |',
            '|---|---|---|---|---|---|---|',
            ...array_map(fn (array $row): string => sprintf(
                '| %s | %s | %s | %s | $%s | %d | %d |',
                ucfirst($row['kind']),
                $row['model'],
                $row['score'] === null ? '–' : number_format($row['score'], 2),
                $this->change($row),
                number_format((float) $row['usd'], 2),
                $row['cases'],
                $row['failures'],
            ), $rows),
            '',
            sprintf('Judge (%s): $%s. Total: $%s.', $run->judge, number_format(max(0, (float) $run->usd - collect($rows)->sum(fn (array $row): float => (float) $row['usd'])), 2), number_format((float) $run->usd, 2)),
        ];

        $moved = $this->moved($run);

        if ($moved !== []) {
            $lines[] = '';
            $lines[] = 'Moved most (ask me to open a case by its number):';
            array_push($lines, ...$moved);
        }

        $lines[] = '';
        $lines[] = $this->judge();
        $lines[] = sprintf('Blind pairs waiting: %d.', EvalPair::query()->waiting()->count());

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function change(array $row): string
    {
        if ($row['score'] === null || $row['previous'] === null) {
            return 'new';
        }

        $change = $row['score'] - $row['previous'];
        $text = ($change >= 0 ? '+' : '−').number_format(abs($change), 2);

        return $row['dropped'] ? "{$text} ⚠️" : $text;
    }

    /**
     * The cases whose score moved most since the same case on the same model last ran.
     *
     * @return list<string>
     */
    private function moved(EvalRun $run): array
    {
        return $run->results()
            ->with('case:id,kind')
            ->where('status', EvalResultStatus::Complete)
            ->get()
            ->map(function (EvalResult $result): ?array {
                $before = EvalResult::query()
                    ->where('eval_case_id', $result->eval_case_id)
                    ->where('model', $result->model)
                    ->where('status', EvalResultStatus::Complete)
                    ->where('eval_run_id', '<', $result->eval_run_id)
                    ->latest('eval_run_id')
                    ->value('score');

                return $before === null ? null : ['result' => $result, 'before' => (float) $before, 'change' => $result->score - (float) $before];
            })
            ->filter(fn (?array $moved): bool => $moved !== null && abs($moved['change']) >= 0.0001)
            ->sortByDesc(fn (array $moved): float => abs($moved['change']))
            ->take(config('donna.evals.moved_shown'))
            ->map(fn (array $moved): string => sprintf(
                '- Case %d (%s, %s): %s → %s',
                $moved['result']->eval_case_id,
                $moved['result']->case->kind->value,
                $moved['result']->model,
                number_format($moved['before'], 2),
                number_format($moved['result']->score, 2),
            ))
            ->values()
            ->all();
    }

    private function judge(): string
    {
        $figure = $this->agreement->figure();

        return match ($figure['trusted']) {
            null => sprintf('Judge not yet checked: %d of your picks so far, %d needed.', $figure['picks'], config('donna.evals.judge_min_picks')),
            true => sprintf('Judge agreed with %d of your last %d picks (%d%%).', $figure['agreed'], $figure['picks'], round($figure['share'] * 100)),
            false => sprintf('Judge untrusted: agreed with only %d of your last %d picks (%d%%, under %d%%).', $figure['agreed'], $figure['picks'], round($figure['share'] * 100), round(config('donna.evals.judge_floor') * 100)),
        };
    }

    private function post(EvalRun $run, string $body): Message
    {
        $message = Message::create([
            'author' => MessageAuthor::Donna,
            'body' => $body,
            'source' => MessageSource::Web,
            'status' => MessageStatus::Complete,
            'meta' => ['eval' => true, 'eval_run_id' => $run->id],
        ]);

        $run->update(['report_message_id' => $message->id]);

        return $message;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function label(array $row): string
    {
        return ucfirst($row['kind']).' on '.$row['model'];
    }
}
