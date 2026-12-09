<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\EvalTool;
use App\Enums\EvalRunStatus;
use App\Evals\Report;
use App\Models\EvalRun;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class EvalReport implements EvalTool, Tool
{
    public function __construct(private Report $report) {}

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'eval_report';
    }

    public function description(): string
    {
        return "The last eval run's table, or, given a number of weeks, how scores moved run by run over that period. Show the table as it is.";
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['weeks' => ['nullable', 'integer', 'min:1', 'max:104']]);

        $runs = EvalRun::query()
            ->where('status', EvalRunStatus::Complete)
            ->when(isset($input['weeks']), fn ($query) => $query->where('finished_at', '>=', now()->subWeeks($input['weeks'])))
            ->latest('id')
            ->get();

        if ($runs->isEmpty()) {
            return isset($input['weeks']) ? "No eval run finished in the last {$input['weeks']} weeks." : 'No eval run has finished yet.';
        }

        if (! isset($input['weeks'])) {
            return $this->report->body($runs->first(), $runs->first()->summary ?? []);
        }

        return implode("\n", [
            '| Run | Finished | Kind | Model | Score | Cost | Cases | Failures |',
            '|---|---|---|---|---|---|---|---|',
            ...$runs->sortBy('id')->flatMap(fn (EvalRun $run): array => array_map(fn (array $row): string => sprintf(
                '| %d | %s | %s | %s | %s | $%s | %d | %d |',
                $run->id,
                $run->finished_at->timezone(config('donna.timezone'))->toDateString(),
                ucfirst($row['kind']),
                $row['model'],
                $row['score'] === null ? '–' : number_format($row['score'], 2),
                number_format((float) $row['usd'], 2),
                $row['cases'],
                $row['failures'],
            ), $run->summary ?? []))->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'weeks' => $schema->integer()->description('How many weeks back to show, run by run. Leave out for the last run only.'),
        ];
    }
}
