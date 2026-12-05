<?php

namespace App\Http\Controllers\Api\V1\Diagnostics;

use App\Http\Controllers\Controller;
use App\Http\Requests\DiagnosticListRequest;
use App\Models\ExtractionRun;
use App\Models\Fact;
use App\Models\Trace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class ExtractionRunController extends Controller
{
    /**
     * The daily extraction's runs, newest first.
     */
    public function index(DiagnosticListRequest $request): JsonResponse
    {
        $runs = ExtractionRun::query()
            ->withSum('costs as cost_usd', 'usd')
            ->latest('id')
            ->limit($request->integer('limit', 30))
            ->get();

        return response()->json(['data' => $runs->map(fn (ExtractionRun $run): array => $this->summary($run))->all()]);
    }

    /**
     * What one run asked the model and what it answered: the answer is what
     * the run decided, and the facts it produced follow from it.
     */
    public function show(ExtractionRun $extractionRun): JsonResponse
    {
        $extractionRun->loadSum('costs as cost_usd', 'usd');

        // Facts carry no link to the run that wrote them: those made as its results were applied are its.
        $facts = $extractionRun->results_applied_at === null ? new Collection : Fact::query()
            ->whereBetween('created_at', [$extractionRun->results_applied_at->subMinute(), $extractionRun->results_applied_at->addMinute()])
            ->orderBy('id')
            ->get(['id', 'statement', 'kind', 'provenance', 'superseded_by_id']);

        return response()->json(['data' => [
            ...$this->summary($extractionRun),
            'requests' => Trace::query()
                ->whereMorphedTo('trigger', $extractionRun)
                ->orderBy('id')
                ->get()
                ->map(fn (Trace $trace): array => [
                    'invocation_id' => $trace->invocation_id,
                    'model' => $trace->model,
                    'request' => $trace->request,
                    'response' => $trace->response,
                    'error' => $trace->error,
                    'duration_ms' => $trace->duration_ms,
                ])->all(),
            'facts_created' => $facts->count(),
            'facts' => $facts->take(200)->map(fn (Fact $fact): array => [
                'id' => $fact->id,
                'statement' => $fact->statement,
                'kind' => $fact->kind->value,
                'provenance' => $fact->provenance->value,
                'superseded_by_id' => $fact->superseded_by_id,
            ])->all(),
        ]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ExtractionRun $run): array
    {
        return [
            'id' => $run->id,
            'status' => $run->status->value,
            'window_start' => $run->window_start->toIso8601String(),
            'window_end' => $run->window_end->toIso8601String(),
            'results_applied_at' => $run->results_applied_at?->toIso8601String(),
            'error' => $run->error,
            'created_at' => $run->created_at?->toIso8601String(),
            'cost_usd' => number_format((float) $run->getAttribute('cost_usd'), 6, '.', ''),
        ];
    }
}
