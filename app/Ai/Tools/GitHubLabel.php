<?php

namespace App\Ai\Tools;

use App\Actions\ActionFailed;
use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\ProposesActions;
use App\Code\RepositoryFinder;
use App\Enums\ActionType;
use App\Integrations\GitHub\Writes\Access;
use App\Integrations\GitHub\Writes\Labels;
use App\Models\Issue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Proposes adding or removing labels on an issue. Only labels from the set
 * Orc defines, and only ones that already exist in the repo: both are
 * checked here, in code, before anything is proposed. It never changes a
 * label itself.
 */
class GitHubLabel implements Classified, Tool
{
    use ProposesActions;

    public function __construct(
        private RepositoryFinder $repositories,
        private Access $access,
        private Labels $labels,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::GitHubLabel];
    }

    public function name(): string
    {
        return 'github_label';
    }

    public function description(): string
    {
        return 'Propose adding or removing labels on a GitHub issue ("mark #42 ready"). Only labels from the set Orc defines, and only ones that already exist in that repo: you never create a label. '
            .'You never change one yourself: unless Josh has granted trust for labels in that repo, a card waits for his tap. '
            .'If it says Orc hasn\'t defined any labels yet, tell Josh so.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'repository' => ['required', 'string', 'max:255'],
            'number' => ['required', 'integer', 'min:1'],
            'add' => ['nullable', 'array'],
            'add.*' => ['string', 'max:100'],
            'remove' => ['nullable', 'array'],
            'remove.*' => ['string', 'max:100'],
            'replaces' => ['nullable', 'integer'],
        ]);

        $repository = $this->repositories->one($input['repository']);

        if (is_string($repository)) {
            return $repository;
        }

        $clean = fn (?array $labels): array => array_values(array_unique(array_filter(array_map(trim(...), $labels ?? []), filled(...))));
        [$add, $remove] = [$clean($input['add'] ?? []), $clean($input['remove'] ?? [])];

        if ($add === [] && $remove === []) {
            return 'Say which label to add or remove. Nothing was proposed.';
        }

        // Orc owns the set: a label outside it is refused whatever the repo has.
        $outside = $this->labels->outsideOrcsSet([...$add, ...$remove]);

        if ($outside !== null) {
            return "Nothing was proposed. {$outside}";
        }

        $issue = Issue::query()->present()->where('repository_id', $repository->id)->where('number', $input['number'])->first();

        if ($issue === null) {
            return "There is no issue #{$input['number']} in {$repository->displayName()}. Labels go on issues. Nothing was proposed.";
        }

        // No write access yet: said before anything is proposed, with how to fix it.
        $refusal = $this->access->refusal($repository);

        if ($refusal !== null) {
            return "Nothing was proposed. {$refusal}";
        }

        // Checked against the repo now: syncing every repo's labels would only go stale.
        try {
            foreach ([...$add, ...$remove] as $label) {
                if (! $this->labels->exists($repository, $label)) {
                    return "Nothing was proposed. The label \"{$label}\" doesn't exist in {$repository->displayName()}, and you never create one. Josh can add it on GitHub.";
                }
            }
        } catch (ActionFailed $unreachable) {
            return "Nothing was proposed. {$unreachable->getMessage()}";
        }

        $on = "{$repository->displayName()} #{$issue->number}";

        return $this->said($this->actions->propose(
            ActionType::GitHubLabel,
            match (true) {
                count($add) === 1 && $remove === [] => "Add label {$add[0]} to {$on}",
                $add === [] && count($remove) === 1 => "Remove label {$remove[0]} from {$on}",
                default => "Change labels on {$on}",
            },
            [
                'repository' => $repository->fullName(),
                'number' => $issue->number,
                'target' => ['type' => $issue->getMorphClass(), 'id' => $issue->id],
                'add' => $add,
                'remove' => $remove,
            ],
            $repository,
            $input['replaces'] ?? null,
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('The repo\'s name, or owner/name.')->required(),
            'number' => $schema->integer()->description('The issue number.')->required(),
            'add' => $schema->array()->items($schema->string())->description('Labels to add.'),
            'remove' => $schema->array()->items($schema->string())->description('Labels to remove.'),
            'replaces' => $schema->integer()->description('The number of a waiting action this is a changed version of.'),
        ];
    }
}
