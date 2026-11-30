<?php

namespace App\Ai\Tools;

use App\Actions\Actions;
use App\Ai\Contracts\Classified;
use App\Ai\Tools\Concerns\ProposesActions;
use App\Code\RepositoryFinder;
use App\Enums\ActionType;
use App\Integrations\GitHub\Orc;
use App\Integrations\GitHub\Writes\Access;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Proposes a new issue, written in Orc's `idea` format so `/orc:ship
 * {number}` can pick it up. It never files it: the action service decides
 * whether it waits for Josh's tap.
 */
class GitHubCreateIssue implements Classified, Tool
{
    use ProposesActions;

    /**
     * GitHub's limit on an issue title, in characters.
     */
    private const int MAX_TITLE = 256;

    public function __construct(
        private RepositoryFinder $repositories,
        private Access $access,
        private Actions $actions,
    ) {}

    public static function changes(): array
    {
        return [ActionType::GitHubIssueCreate];
    }

    public function name(): string
    {
        return 'github_create_issue';
    }

    public function description(): string
    {
        return 'Propose a new GitHub issue, when Josh says to file one ("write that up as an issue"). It is written as an Orc idea, so `/orc:ship {number}` can pick it up: '
            .'give the goal and the why in Josh\'s own words, the rough scope only if he gave one, and what he left open. Don\'t invent scope or answers. '
            .'You never file it yourself: unless Josh has granted trust for issues in that repo, a card with the exact title and text waits for his tap. '
            .'To change a draft he hasn\'t approved, call this again with `replaces`.';
    }

    public function handle(Request $request): string
    {
        $input = $request->validate([
            'repository' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string'],
            'goal' => ['required', 'string'],
            'why' => ['nullable', 'string'],
            'rough_scope' => ['nullable', 'string'],
            'open_questions' => ['nullable', 'array'],
            'open_questions.*' => ['string'],
            'replaces' => ['nullable', 'integer'],
        ]);

        $repository = $this->repositories->one($input['repository']);

        if (is_string($repository)) {
            return $repository;
        }

        $title = Str::limit(Str::squish($input['title']), self::MAX_TITLE - 1, '…');
        $body = Orc::idea($input['goal'], $input['why'] ?? null, $input['rough_scope'] ?? null, $input['open_questions'] ?? []);

        if ($title === '' || blank(trim($input['goal'])) || mb_strlen($body) > GitHubComment::MAX_BODY) {
            return mb_strlen($body) > GitHubComment::MAX_BODY
                ? 'An issue can be at most '.number_format(GitHubComment::MAX_BODY).' characters. Nothing was proposed.'
                : 'An issue needs a title and a goal. Nothing was proposed.';
        }

        // No write access yet: said before anything is proposed, with how to fix it.
        $refusal = $this->access->refusal($repository);

        if ($refusal !== null) {
            return "Nothing was proposed. {$refusal}";
        }

        return $this->said($this->actions->propose(
            ActionType::GitHubIssueCreate,
            "New issue in {$repository->displayName()}: {$title}",
            ['repository' => $repository->fullName(), 'title' => $title, 'body' => $body],
            $repository,
            $input['replaces'] ?? null,
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'repository' => $schema->string()->description('The repo\'s name, or owner/name.')->required(),
            'title' => $schema->string()->description('A short plain phrase naming the idea.')->required(),
            'goal' => $schema->string()->description('What Josh wants, in his words.')->required(),
            'why' => $schema->string()->description('Why, in his words. Leave out if he didn\'t say.'),
            'rough_scope' => $schema->string()->description('Only what he gave: what is in, what is out, constraints. Leave out if he gave none.'),
            'open_questions' => $schema->array()->items($schema->string())->description('Each thing he left unresolved or said he was unsure of. Don\'t go looking for more.'),
            'replaces' => $schema->integer()->description('The number of a waiting action this is a changed draft of. That one can then no longer be approved.'),
        ];
    }
}
