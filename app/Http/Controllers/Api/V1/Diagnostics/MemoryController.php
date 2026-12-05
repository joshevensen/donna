<?php

namespace App\Http\Controllers\Api\V1\Diagnostics;

use App\Http\Controllers\Controller;
use App\Http\Requests\DiagnosticListRequest;
use App\Models\CharacterProfile;
use App\Models\Fact;
use App\Models\Person;
use App\Models\Project;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MemoryController extends Controller
{
    /**
     * What she knows, with when each thing was learned and, where it is
     * recorded, from which message. `limit` applies to each section.
     */
    public function index(DiagnosticListRequest $request): JsonResponse
    {
        $limit = $request->integer('limit', 50);
        $like = $request->filled('q') ? '%'.addcslashes($request->string('q')->value(), '%_\\').'%' : null;

        $facts = Fact::query()
            ->with(['people:id,name', 'projects:id,name', 'topics:id,name'])
            ->unless($request->boolean('include_superseded'), fn (Builder $query) => $query->active())
            ->when($like, fn (Builder $query) => $query->where('statement', 'ilike', $like))
            ->latest('id')
            ->limit($limit)
            ->get();

        $topics = Topic::query()
            ->addSelect(['first_message_id' => DB::table('message_topic')->selectRaw('min(message_id)')->whereColumn('topic_id', 'topics.id')])
            ->when($like, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('summary', 'ilike', $like)))
            ->latest('id')
            ->limit($limit)
            ->get();

        $people = Person::query()
            ->when($like, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('summary', 'ilike', $like)))
            ->latest('id')
            ->limit($limit)
            ->get();

        $projects = Project::query()
            ->when($like, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('summary', 'ilike', $like)))
            ->latest('id')
            ->limit($limit)
            ->get();

        return response()->json(['data' => [
            'facts' => $facts->map(fn (Fact $fact): array => [
                'id' => $fact->id,
                'statement' => $fact->statement,
                'kind' => $fact->kind->value,
                'confidence' => $fact->confidence,
                'provenance' => $fact->provenance->value,
                'source_message_id' => $fact->source_message_id,
                'created_at' => $fact->created_at?->toIso8601String(),
                'superseded_by_id' => $fact->superseded_by_id,
                'superseded_at' => $fact->superseded_at?->toIso8601String(),
                'retrieval_count' => $fact->retrieval_count,
                'last_retrieved_at' => $fact->last_retrieved_at?->toIso8601String(),
                'about' => [
                    'people' => $fact->people->pluck('name')->all(),
                    'projects' => $fact->projects->pluck('name')->all(),
                    'topics' => $fact->topics->pluck('name')->all(),
                ],
            ])->all(),
            'topics' => $topics->map(fn (Topic $topic): array => [
                'id' => $topic->id,
                'name' => $topic->name,
                'summary' => $topic->summary,
                'first_discussed_at' => $topic->first_discussed_at?->toIso8601String(),
                'last_discussed_at' => $topic->last_discussed_at?->toIso8601String(),
                'created_at' => $topic->created_at?->toIso8601String(),
                'first_message_id' => $topic->getAttribute('first_message_id'),
            ])->all(),
            'people' => $people->map(fn (Person $person): array => [
                'id' => $person->id,
                'kind' => $person->kind->value,
                'name' => $person->name,
                'aliases' => $person->aliases,
                'relationship' => $person->relationship,
                'summary' => $person->summary,
                'created_at' => $person->created_at?->toIso8601String(),
            ])->all(),
            'projects' => $projects->map(fn (Project $project): array => [
                'id' => $project->id,
                'name' => $project->name,
                'aliases' => $project->aliases,
                'tier' => $project->tier,
                'status' => $project->status->value,
                'summary' => $project->summary,
                'created_at' => $project->created_at?->toIso8601String(),
            ])->all(),
            // Every version of her character, newest first. The text itself is left out: it is long and Josh decides it.
            'character' => CharacterProfile::query()->latest('version')->limit($limit)->get()
                ->map(fn (CharacterProfile $profile): array => [
                    'id' => $profile->id,
                    'version' => $profile->version,
                    'status' => $profile->status->value,
                    'change_summary' => $profile->change_summary,
                    'proposed_in_message_id' => $profile->proposed_in_message_id,
                    'decided_at' => $profile->decided_at?->toIso8601String(),
                    'created_at' => $profile->created_at?->toIso8601String(),
                ])->all(),
        ]]);
    }
}
