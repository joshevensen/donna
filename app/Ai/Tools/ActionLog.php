<?php

namespace App\Ai\Tools;

use App\Ai\Contracts\Classified;
use App\Enums\ActionStatus;
use App\Models\Action;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Reads the log of what Donna has done. She doesn't report her actions
 * unless Josh asks; when he does, the answer comes from here, not from what
 * she thinks she remembers. A query, formatted by code.
 */
class ActionLog implements Classified, Tool
{
    private const int LIMIT = 60;

    public static function changes(): array
    {
        return [];
    }

    public function name(): string
    {
        return 'action_log';
    }

    public function description(): string
    {
        return 'The log of everything you have changed: memory, people, projects, files, and what you posted or asked to post on GitHub, with whether Josh approved it. '
            .'Use it when he asks what you did ("what did you do today?", "what\'s waiting on me?"). Answer from it, not from memory.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'period' => ['nullable', Rule::in(['today', 'yesterday', 'week'])],
            'waiting' => ['nullable', 'boolean'],
        ]);

        $now = CarbonImmutable::now(config('donna.timezone'));

        [$from, $to] = match ($input['period'] ?? 'today') {
            'yesterday' => [$now->subDay()->startOfDay(), $now->startOfDay()],
            'week' => [$now->subDays(6)->startOfDay(), $now],
            default => [$now->startOfDay(), $now],
        };

        $waiting = (bool) ($input['waiting'] ?? false);

        $actions = Action::query()
            ->when($waiting, fn ($query) => $query->pending(), fn ($query) => $query->whereBetween('proposed_at', [$from->utc(), $to->utc()]))
            ->orderByDesc('id')
            ->limit(self::LIMIT + 1)
            ->get();

        if ($actions->isEmpty()) {
            return $waiting ? 'Nothing is waiting for Josh\'s approval.' : 'Nothing in the log for that period.';
        }

        return ($waiting ? 'Waiting for Josh\'s approval' : 'What you did')." (newest first):\n"
            .$actions->take(self::LIMIT)->map(fn (Action $action): string => '- '
                .$action->proposed_at->timezone(config('donna.timezone'))->format('M j, g:i A').": {$action->summary}".$this->how($action)
                // A waiting draft in full, so she can reword it exactly when asked.
                .($waiting && $action->words() !== '' ? " (action #{$action->id})\n".Str::of($action->words())->explode("\n")->map(fn (string $line): string => "    {$line}")->implode("\n") : ''))->implode("\n")
            .($actions->count() > self::LIMIT ? "\n(There are more; ask for a shorter period.)" : '');
    }

    /**
     * How an action came to run, or where it stands.
     */
    private function how(Action $action): string
    {
        $link = filled($action->result['url'] ?? null) ? " {$action->result['url']}" : '';

        return match (true) {
            $action->status === ActionStatus::Pending => ' (waiting for Josh\'s tap)',
            $action->status === ActionStatus::Declined => ' (Josh declined it)',
            $action->status === ActionStatus::Superseded => ' (replaced by a newer draft)',
            $action->outcomeIsUnknown() => " (unknown whether it happened: {$action->error})",
            $action->status === ActionStatus::Failed => " (failed: {$action->error})",
            $action->status === ActionStatus::Executing => ' (under way)',
            $action->trust_grant_id !== null => " (on your own, under trust){$link}",
            ! $action->autonomous => " (Josh approved it){$link}",
            default => '',
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()->enum(['today', 'yesterday', 'week'])->description('Defaults to today.'),
            'waiting' => $schema->boolean()->description('True for only what is waiting for his approval, whenever it was proposed.'),
        ];
    }
}
