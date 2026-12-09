<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Catalog\Catalog;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Action;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * What changed in the model catalog, read from the action log: models set,
 * switches proposed and how Josh answered, approvals, prices, margins and
 * floors. A query, formatted by code.
 */
class ModelHistory implements Classified, Tool
{
    private const int LIMIT = 40;

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'model_history';
    }

    public function description(): string
    {
        return 'The history of your model catalog, newest first: which model each capability was set to and when, switches you proposed and what Josh did with them, '
            .'approvals, prices, margins and floors. Answer "when did tagging change?" from it.';
    }

    public function handle(Request $request): string
    {
        $actions = Action::query()
            ->whereIn('type', [ActionType::ModelSet, ActionType::ModelFit, ActionType::ModelPrice, ActionType::CapabilitySet])
            ->orderByDesc('id')
            ->limit(self::LIMIT + 1)
            ->get();

        if ($actions->isEmpty()) {
            return 'Nothing has changed in the model catalog since it was set up.';
        }

        return "Model catalog changes (newest first):\n"
            .$actions->take(self::LIMIT)->map(fn (Action $action): string => '- '
                .$action->proposed_at->timezone(config('donna.timezone'))->format('M j, Y, g:i A').": {$action->summary}".$this->how($action))->implode("\n")
            .($actions->count() > self::LIMIT ? "\n(Older changes are not shown.)" : '');
    }

    private function how(Action $action): string
    {
        if ($action->type !== ActionType::ModelSet) {
            return '';
        }

        $who = ($action->payload['suggested'] ?? false) ? 'suggested from eval scores' : "on Josh's word";
        $scores = $action->payload['scores'] ?? [];

        if (($scores['from'] ?? null) !== null || ($scores['to'] ?? null) !== null) {
            $score = fn (?float $value): string => $value === null ? 'unscored' : Catalog::number($value);
            $who .= "; scores then {$score($scores['from'] ?? null)} → {$score($scores['to'] ?? null)}";
        }

        return match ($action->status) {
            ActionStatus::Executed => " ({$who}; applied)",
            ActionStatus::Pending => " ({$who}; waiting for Josh's tap)",
            ActionStatus::Declined => " ({$who}; Josh declined)",
            ActionStatus::Superseded => " ({$who}; replaced)",
            ActionStatus::Failed => " ({$who}; not applied: {$action->error})",
            ActionStatus::Executing => " ({$who}; under way)",
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
