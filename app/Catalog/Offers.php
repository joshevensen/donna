<?php

namespace App\Catalog;

use App\Actions\Actions;
use App\Ai\Tools\Concerns\ProposesActions;
use App\Enums\ActionType;
use App\Enums\Capability;
use App\Evals\Estimate;
use App\Evals\EvalRuns;
use App\Models\Action;
use App\Models\AiModel;

/**
 * Offers 6.2's on-demand eval run where the catalog needs scores: on a new
 * model once Josh has approved where to try it and given its price, and on
 * models whose scores are too old to choose between. An offer is a card
 * with the estimated cost; nothing runs or is spent until he taps it.
 */
class Offers
{
    use ProposesActions;

    public function __construct(private Actions $actions, private EvalRuns $runs, private Estimate $estimate) {}

    /**
     * Offer a run on a model that can now be tried and has no scores yet,
     * for every capability it is approved for. Null when there is nothing
     * to offer; otherwise what to tell her.
     */
    public function forNewModel(AiModel $model): ?string
    {
        $model->load('capabilities');

        $current = app(Catalog::class)->current();

        $capabilities = collect(Capability::cases())
            ->filter(fn (Capability $capability): bool => $model->canBeUsedFor($capability)
                && ! $model->status->isLeaving()
                && ($current[$capability->value] ?? null) !== $model->id
                && $model->capability($capability)?->score === null)
            ->values();

        if ($capabilities->isEmpty()) {
            return null;
        }

        $models = $capabilities->mapWithKeys(fn (Capability $capability): array => [$capability->value => [$model->model_id]])->all();

        return $this->offer($models, ['ai_model_id' => $model->id], "Try {$model->name()}");
    }

    /**
     * Propose a run on these models per kind, replacing an earlier offer of the same `$about`
     * that still waits. Empty set: say so instead.
     *
     * @param  array<string, list<string>>  $models
     * @param  array<string, mixed>  $about  What the offer is for, kept on the card's payload.
     */
    public function offer(array $models, array $about, string $title): string
    {
        $cases = $this->runs->cases($models);

        if ($cases->isEmpty()) {
            return 'There are no eval cases for '.implode(' or ', array_keys($models)).' yet, so no eval run can be offered.';
        }

        $usd = $this->estimate->usd($cases, $models);

        $earlier = Action::query()->pending()->where('type', ActionType::EvalRun)->get()
            ->first(fn (Action $action): bool => array_intersect_assoc($about, $action->payload) === $about);

        $outcome = $this->actions->propose(
            ActionType::EvalRun,
            sprintf('%s: run evals on %s (%d cases), about $%s', $title, implode(', ', array_keys($models)), $cases->count(), number_format((float) $usd, 2)),
            ['models' => $models, 'cases' => $cases->count(), 'estimated_usd' => $usd, ...$about],
            replaces: $earlier?->id,
        );

        return 'Offered an eval run: '.$this->said($outcome);
    }
}
