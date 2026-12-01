<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\ProposesActions;
use App\Code\RepositoryFinder;
use App\Enums\ActionType;
use App\Integrations\GitHub\Writes\Access;
use App\Models\Issue;
use App\Models\PullRequest;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Proposes a comment on an issue or pull request. It never posts: the
 * action service decides whether it waits for Josh's tap.
 */
class GitHubComment implements Classified, Tool
{
    use ProposesActions;

    /**
     * GitHub's limit on a comment or an issue body, in characters.
     */
    public const int MAX_BODY = 65536;

    public function __construct(
        private RepositoryFinder $repositories,
        private Access $access,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::GitHubComment];
    }

    public function name(): string
    {
        return 'github_comment';
    }

    public function description(): string
    {
        return 'Propose a comment on a GitHub issue or pull request, when Josh asks for one. You never post it yourself: '
            .'unless Josh has granted trust for comments in that repo, a card with the exact words waits for his tap. '
            .'It is posted by Donna\'s GitHub App, not under his name. To change a draft he hasn\'t approved, call this again with `replaces`.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'repository' => ['required', 'string', 'max:255'],
            'number' => ['required', 'integer', 'min:1'],
            'body' => ['required', 'string'],
            'replaces' => ['nullable', 'integer'],
        ]);

        $repository = $this->repositories->one($input['repository']);

        if (is_string($repository)) {
            return $repository;
        }

        $body = trim($input['body']);

        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            return $body === '' ? 'The comment is empty. Nothing was proposed.' : 'A comment can be at most '.number_format(self::MAX_BODY).' characters. Nothing was proposed.';
        }

        $on = Issue::query()->present()->where('repository_id', $repository->id)->where('number', $input['number'])->first()
            ?? PullRequest::query()->where('repository_id', $repository->id)->where('number', $input['number'])->first();

        if ($on === null) {
            return "There is no #{$input['number']} in {$repository->displayName()}. Nothing was proposed.";
        }

        // No write access yet: said before anything is proposed, with how to fix it.
        $refusal = $this->access->refusal($repository);

        if ($refusal !== null) {
            return "Nothing was proposed. {$refusal}";
        }

        return $this->said($this->actions->propose(
            ActionType::GitHubComment,
            "Comment on {$repository->displayName()} #{$on->number}",
            [
                'repository' => $repository->fullName(),
                'number' => $on->number,
                'target' => ['type' => $on->getMorphClass(), 'id' => $on->id],
                'body' => $body,
            ],
            $repository,
            $input['replaces'] ?? null,
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('The repo\'s name, or owner/name.')->required(),
            'number' => $schema->integer()->description('The issue or pull request number.')->required(),
            'body' => $schema->string()->description('The comment, exactly as it should be posted, in markdown.')->required(),
            'replaces' => $schema->integer()->description('The number of a waiting action this is a changed draft of. That one can then no longer be approved.'),
        ];
    }
}
