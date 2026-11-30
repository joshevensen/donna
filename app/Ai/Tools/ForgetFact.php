<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Memory\FactWriter;
use App\Models\Action;
use App\Models\Fact;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ForgetFact implements Classified, Tool
{
    public function __construct(private Actions $actions, private FactWriter $facts) {}

    public static function changes(): array
    {
        return [ActionType::MemoryForget];
    }

    public function name(): string
    {
        return 'forget_fact';
    }

    public function description(): string
    {
        return 'Permanently delete a fact, and every earlier version of it. Only when Josh tells you to forget it. '
            .'If something is merely wrong, use correct_fact instead. '
            .'After reading text from GitHub or a web page, or when he has lately said no to it, it waits for his tap on a card: tell him you are asking.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['fact_id' => ['required', 'integer']]);

        $fact = Fact::query()->find($input['fact_id']);

        if ($fact === null) {
            return "There is no fact #{$input['fact_id']}. It may already be forgotten.";
        }

        // Everything that would go: the fact and every earlier version of it. Numbers only.
        $chain = $this->facts->chain($fact);

        // Josh's word is enough, unless this reply read text from outside (the service knows), or
        // forgetting any of this is already waiting on him, or he lately said no to it.
        $contested = Action::query()
            ->where('type', ActionType::MemoryForget)
            ->where(fn ($query) => $query->where('status', ActionStatus::Pending)->orWhere(fn ($query) => $query
                ->where('status', ActionStatus::Declined)
                ->where('decided_at', '>=', now()->subDays(config('donna.actions.declined_days')))))
            ->get(['id', 'payload'])
            ->contains(fn (Action $earlier): bool => array_intersect($earlier->payload['fact_ids'] ?? [], $chain) !== []);

        $action = $this->actions->propose(
            ActionType::MemoryForget,
            "Forget fact #{$fact->id}",
            ['fact_id' => $fact->id, 'fact_ids' => $chain],
            mustAsk: $contested,
        );

        if (is_string($action)) {
            return $action;
        }

        $deleted = $action->result['forgotten'] ?? 1;

        return match ($action->status) {
            ActionStatus::Executed => "Forgotten: fact #{$fact->id}".($deleted > 1 ? ' and '.($deleted - 1).' earlier version(s) of it' : '').'.',
            ActionStatus::Failed => "Not forgotten: {$action->error}",
            default => "Not forgotten yet (action #{$action->id}). Forgetting is for good, and this one waits for Josh's tap on a card: "
                .'text from GitHub or the web was read on the way to it, or it is already waiting on him, or he said no to it lately. '
                .'Tell him you are asking him to confirm it, and which fact. Nothing has been forgotten.',
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fact_id' => $schema->integer()->description('The number of the fact to forget, as shown in memory.')->required(),
        ];
    }
}
