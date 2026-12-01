<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Actions\Change;
use App\Actions\Trust;
use App\Ai\Contracts\Classified;
use App\Code\RepositoryFinder;
use App\Enums\ActionType;
use App\Models\Action;
use App\Models\Repository;
use App\Models\TrustGrant;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Takes trust back, at once and with no card: tightening can't hurt. Josh
 * names a repo, a project or an account, and it applies to the repos in it
 * right now. Everything the name could stand for is covered, since asking
 * once more than he meant costs a tap and nothing else.
 */
class RevokeTrust implements Classified, Tool
{
    public function __construct(
        private RepositoryFinder $repositories,
        private Trust $trust,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::TrustRevoke];
    }

    public function name(): string
    {
        return 'revoke_trust';
    }

    public function description(): string
    {
        return 'Go back to asking Josh first, when he says so ("check with me before commenting on ptrnformat", "ask me again"). It takes effect at once, with no card. '
            .'Name a repo, a project or an account: it applies to the repos in it now. Leave `kind` out to ask before everything there. '
            .'After it, you offer to stop asking again only after ten new approvals as written.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'where' => ['required', 'string', 'max:255'],
            'kind' => ['nullable', Rule::in(array_keys(ActionType::trustable()))],
        ]);

        $repositories = $this->repositories->everything($input['where']);

        if ($repositories->isEmpty()) {
            return "Nothing is called \"{$input['where']}\": no repo, project or account. list_repositories shows what there is. Nothing changed.";
        }

        $types = isset($input['kind']) ? [ActionType::trustable()[$input['kind']]] : array_values(ActionType::trustable());

        return $this->actions->once(ActionType::TrustRevoke, ['revoke_trust', $repositories->modelKeys(), $input['kind'] ?? null], function () use ($repositories, $types): Change|string {
            // A card asking to loosen it there is answered by this too. Cards first, then
            // the grants: the same order a tap on Decline takes them in.
            $cards = Action::query()->pending()
                ->where('type', ActionType::TrustGrant)
                ->whereIn('repository_id', $repositories->modelKeys())
                ->get()
                ->filter(fn (Action $card): bool => in_array(ActionType::from($card->payload['action_type']), $types, true))
                ->each(fn (Action $card) => $this->actions->decline($card));

            $revoked = $this->trust->revoke($repositories, $types);

            $where = $repositories->count() > 3
                ? $repositories->count().' repos'
                : $repositories->map(fn (Repository $repository): string => $repository->displayName())->implode(', ');

            if ($revoked->isEmpty() && $cards->isEmpty()) {
                return "You weren't trusted with that in {$where}, and nothing was counting toward it: you already ask every time. Nothing changed.";
            }

            // Named by what was actually held or counting there, not by everything that was asked about.
            $affected = $revoked->map(fn (TrustGrant $grant): ActionType => $grant->action_type)
                ->concat($cards->map(fn (Action $card): ActionType => ActionType::from($card->payload['action_type'])))
                ->unique()
                ->sortBy(fn (ActionType $type): int => (int) array_search($type, array_values(ActionType::trustable()), true))
                ->map(fn (ActionType $type): string => $type->plural())
                ->implode(', ');

            return new Change(
                message: "Done, at once: you ask before {$affected} in {$where} again"
                    .(count($types) > 1 ? ', and before anything else there' : '')
                    .'. You offer to stop asking there only after ten new approvals as written. Tell Josh in a line.',
                summary: "Trust taken back: {$affected} on {$where}",
                payload: [
                    'repository_ids' => $repositories->modelKeys(),
                    'action_types' => array_map(fn (ActionType $type): string => $type->value, $types),
                    'trust_grant_ids' => $revoked->map(fn (TrustGrant $grant): int => $grant->id)->all(),
                ],
                repository: $repositories->count() === 1 ? $repositories->first() : null,
            );
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'where' => $schema->string()->description('A repo, a project or a GitHub account, by name.')->required(),
            'kind' => $schema->string()->enum(array_keys(ActionType::trustable()))->description('Only this kind: comment, issue or label. Leave out for all three.'),
        ];
    }
}
