<?php

namespace App\Catalog\Jobs;

use App\Actions\Actions;
use App\Actions\ReplyAttempt;
use App\Catalog\Catalog;
use App\Catalog\Models;
use App\Catalog\Offers;
use App\Catalog\Warnings;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Enums\Capability;
use App\Models\Action;
use App\Models\AiModel;
use App\Models\AiModelCapability;
use App\Models\CapabilitySetting;
use App\Models\EvalRun;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

/**
 * After every finished eval run, checks each capability for a model that
 * would do its job for less, by a rule in code over numbers Josh can read:
 *
 * 1. Only scores from the last `catalog.score_days` count. With no recent
 *    score for the current model there is nothing to compare against.
 * 2. A candidate is approved for the capability, priced, not on its way
 *    out, recently scored, clears the floor, and is no more than the margin
 *    below the current model's score.
 * 3. Of the candidates that cost less per case (measured in the runs, not
 *    list prices), the cheapest is proposed; ties go to the higher score.
 * 4. When the current model is below its floor, or deprecated or retired,
 *    the cheapest model that clears the floor is proposed, even if it costs more.
 *
 * A switch is proposed to `Actions` with `mustAsk`: it always waits for
 * Josh's tap, and `model.set` is never offered for trust. One he declined
 * isn't proposed again until a newer run changes the scores. When the
 * only scores that would make a case are too old, a fresh run is offered
 * instead, with its cost, and nothing starts until he taps it.
 */
class ProposeSwitches implements ShouldQueue
{
    use Queueable;

    public function __construct(public EvalRun $run) {}

    public function handle(Actions $actions, ReplyAttempt $attempt, Models $models, Offers $offers): void
    {
        // The cards sit under the run's report, where Josh reads the scores.
        if ($this->run->reportMessage !== null) {
            $attempt->begin($this->run->reportMessage);
        }

        $since = now()->subDays(config('donna.catalog.score_days'));

        foreach (Capability::cases() as $capability) {
            $models->forget();
            $this->consider($models->setting($capability), $since, $actions, $offers);
        }
    }

    private function consider(CapabilitySetting $setting, CarbonInterface $since, Actions $actions, Offers $offers): void
    {
        $capability = $setting->capability;
        $current = $setting->model;
        $currentRow = $current->capability($capability);
        $currentFresh = $currentRow?->scoredSince($since) ?? false;
        $belowFloor = $current->status->isLeaving() || ($currentFresh && $currentRow->score < $setting->floor);

        if (! $belowFloor && ! $currentFresh) {
            $this->offerFreshRun($setting, $this->others($setting)->filter(fn (AiModel $model): bool => $model->capability($capability)->score >= $setting->floor), $offers);

            return;
        }

        $qualifies = fn (AiModelCapability $row): bool => $row->score >= $setting->floor
            && ($belowFloor || (
                $row->score >= $currentRow->score - $setting->margin - 1e-9
                && (float) $row->cost_per_case_usd < (float) $currentRow->cost_per_case_usd
            ));

        $scored = $this->others($setting)->filter(fn (AiModel $model): bool => $model->capability($capability)->score !== null && $qualifies($model->capability($capability)));
        [$fresh, $stale] = $scored->partition(fn (AiModel $model): bool => $model->capability($capability)->scoredSince($since));

        $choice = $fresh->sortBy([
            fn (AiModel $a, AiModel $b): int => (float) $a->capability($capability)->cost_per_case_usd <=> (float) $b->capability($capability)->cost_per_case_usd,
            fn (AiModel $a, AiModel $b): int => $b->capability($capability)->score <=> $a->capability($capability)->score,
        ])->first();

        if ($choice !== null) {
            $this->proposeSwitch($setting, $choice, $belowFloor, $actions);

            return;
        }

        $this->offerFreshRun($setting, $stale, $offers);
    }

    /**
     * Every model that could take the capability over: approved there, priced, and not on its way out.
     *
     * @return Collection<int, AiModel>
     */
    private function others(CapabilitySetting $setting): Collection
    {
        return AiModel::query()->with('capabilities')->whereKeyNot($setting->ai_model_id)->get()
            ->filter(fn (AiModel $model): bool => $model->canBeUsedFor($setting->capability) && ! $model->status->isLeaving())
            ->values();
    }

    private function proposeSwitch(CapabilitySetting $setting, AiModel $to, bool $belowFloor, Actions $actions): void
    {
        $capability = $setting->capability;
        $from = $setting->model;
        $fromRow = $from->capability($capability);
        $toRow = $to->capability($capability);

        // The scores, not the runs: a weekly run that measures the same again doesn't bring a declined switch back.
        $basis = self::basis([$capability->value, $from->id, $fromRow?->score, $to->id, $toRow->score]);

        if ($this->declined(ActionType::ModelSet, $basis)) {
            return;
        }

        $actions->propose(
            ActionType::ModelSet,
            ucfirst($capability->value).": switch from {$from->name()} to {$to->name()}",
            [
                'capability' => $capability->value,
                'ai_model_id' => $to->id,
                'model_id' => $to->model_id,
                'from_ai_model_id' => $from->id,
                'from_model_id' => $from->model_id,
                'suggested' => true,
                'scores' => ['from' => $fromRow?->score, 'to' => $toRow->score],
                'cost_per_case_usd' => ['from' => $fromRow?->cost_per_case_usd, 'to' => $toRow->cost_per_case_usd],
                'eval_run_ids' => ['from' => $fromRow?->eval_run_id, 'to' => $toRow->eval_run_id],
                'margin' => $setting->margin,
                'floor' => $setting->floor,
                'basis' => $basis,
                'card' => $this->card($setting, $to, $belowFloor),
            ],
            mustAsk: true,
        );
    }

    /**
     * The card's text, by code: both scores, the margin or floor, the cost difference, where the scores are from, and warnings.
     */
    private function card(CapabilitySetting $setting, AiModel $to, bool $belowFloor): string
    {
        $capability = $setting->capability;
        $from = $setting->model;
        $fromRow = $from->capability($capability);
        $toRow = $to->capability($capability);
        $score = fn (?AiModelCapability $row): string => $row?->score === null ? 'no recent score' : Catalog::number($row->score);

        $why = match (true) {
            $from->status->isLeaving() => "{$from->name()} is {$from->status->value}".($from->retires_at === null ? '' : ' (retires '.$from->retires_at->timezone(config('donna.timezone'))->format('M j, Y').')')
                .". {$to->name()} scores {$score($toRow)}, clearing your ".Catalog::number($setting->floor).' floor.',
            $belowFloor => "{$from->name()} scores {$score($fromRow)}, below your ".Catalog::number($setting->floor)." floor. {$to->name()} scores {$score($toRow)}, the cheapest that clears it.",
            default => "{$to->name()} scores {$score($toRow)} against {$from->name()}'s {$score($fromRow)}, within your ".Catalog::number($setting->margin).' margin.',
        };

        $lines = [
            ucfirst($capability->value).": {$from->name()} → {$to->name()}",
            $why,
            $this->cost($fromRow, $toRow),
            'Scores from '.collect([$fromRow, $toRow])->filter(fn (?AiModelCapability $row): bool => $row?->eval_run_id !== null)
                ->map(fn (AiModelCapability $row): string => "run {$row->eval_run_id} (".$row->scored_at->timezone(config('donna.timezone'))->format('M j').')')
                ->unique()->implode(' and ').'.',
            ...Warnings::for($to, $capability),
            'Only the model changes; effort, token limits and caching stay as they are.',
        ];

        return implode("\n", array_filter($lines));
    }

    private function cost(?AiModelCapability $from, AiModelCapability $to): ?string
    {
        $before = (float) ($from?->cost_per_case_usd ?? 0);
        $after = (float) $to->cost_per_case_usd;

        if ($before <= 0) {
            return 'Cost per case: $'.Catalog::number($after, 4).'.';
        }

        $change = $after < $before
            ? 'about '.round((1 - $after / $before) * 100).'% less'
            : 'about '.round(($after / $before - 1) * 100).'% more';

        return sprintf('Cost per case: $%s against $%s, %s.', Catalog::number($after, 4), Catalog::number($before, 4), $change);
    }

    /**
     * The scores that would make a case are too old: offer a run on the current model and those models, with its cost.
     *
     * @param  Collection<int, AiModel>  $models
     */
    private function offerFreshRun(CapabilitySetting $setting, Collection $models, Offers $offers): void
    {
        if ($models->isEmpty()) {
            return;
        }

        $capability = $setting->capability;
        $models = collect([$setting->model])->merge($models);
        $basis = self::basis([
            'fresh', $capability->value,
            ...$models->map(fn (AiModel $model): array => [$model->id, $model->capability($capability)?->eval_run_id])->all(),
        ]);

        if ($this->declined(ActionType::EvalRun, $basis)) {
            return;
        }

        // A retired model can't be called, so it isn't replayed.
        $replayed = $models->filter(fn (AiModel $model): bool => $model->canBeUsedFor($capability))->pluck('model_id')->unique()->values()->all();

        $offers->offer([$capability->value => $replayed], ['capability' => $capability->value, 'basis' => $basis], ucfirst($capability->value).': fresh scores before choosing');
    }

    private function declined(ActionType $type, string $basis): bool
    {
        return Action::query()
            ->where('type', $type)
            ->where('status', ActionStatus::Declined)
            ->where('payload->basis', $basis)
            ->exists();
    }

    /**
     * What a proposal was worked out from: the same numbers give the same basis.
     *
     * @param  list<mixed>  $numbers
     */
    private static function basis(array $numbers): string
    {
        return hash('sha256', json_encode($numbers));
    }
}
