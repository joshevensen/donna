<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Enums\ActionStatus;
use App\Enums\ActionType;
use App\Models\Fact;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ForgetFact implements Classified, Tool
{
    public function __construct(private Actions $actions) {}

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
            .'If this reply has read text from GitHub or a web page, it waits for his tap on a card: tell him you are asking.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate(['fact_id' => ['required', 'integer']]);

        if (! Fact::query()->whereKey($input['fact_id'])->exists()) {
            return "There is no fact #{$input['fact_id']}. It may already be forgotten.";
        }

        // Josh's word is enough, unless this reply read text from outside: the service decides, not her.
        $action = $this->actions->propose(ActionType::MemoryForget, "Forget fact #{$input['fact_id']}", ['fact_id' => $input['fact_id']]);

        if (is_string($action)) {
            return $action;
        }

        $deleted = $action->result['forgotten'] ?? 1;

        return match ($action->status) {
            ActionStatus::Executed => "Forgotten: fact #{$input['fact_id']}".($deleted > 1 ? ' and '.($deleted - 1).' earlier version(s) of it' : '').'.',
            ActionStatus::Failed => "Not forgotten: {$action->error}",
            default => "Not forgotten yet (action #{$action->id}). This reply read text from outside (GitHub or the web), so forgetting waits for Josh's tap: "
                .'a card for it sits under your reply. Tell him you are asking him to confirm it, and which fact.',
        };
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fact_id' => $schema->integer()->description('The number of the fact to forget, as shown in memory.')->required(),
        ];
    }
}
