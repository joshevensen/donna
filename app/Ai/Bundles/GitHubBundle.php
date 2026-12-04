<?php

namespace App\Ai\Bundles;

use App\Ai\Tools\CodeRead;
use App\Ai\Tools\CodeSearch;
use App\Ai\Tools\CodeTree;
use App\Ai\Tools\FindWork;
use App\Ai\Tools\GitHubComment;
use App\Ai\Tools\GrantTrust;
use App\Ai\Tools\LinkRepository;
use App\Ai\Tools\ListRepositories;
use App\Ai\Tools\ProjectStatus;
use App\Ai\Tools\ReadDoc;
use App\Ai\Tools\ReadIssue;
use App\Ai\Tools\RevokeTrust;
use App\Models\Integration;
use Laravel\Ai\Contracts\Tool;

/**
 * Donna's GitHub tools. The ones that read, read her own synced tables,
 * never GitHub. The ones that write never write: each proposes an action,
 * and `App\Actions\Actions` decides whether it runs or waits for Josh's
 * tap. They are a bundle because they are only wanted when the talk turns
 * to code: Donna passes a bundle's tools to the model deferred, so their
 * definitions cost nothing until it looks for them.
 *
 * This is the pattern for every later integration: its own bundle, offered
 * only once the integration is connected.
 */
class GitHubBundle
{
    /**
     * Nothing to offer until `donna:github` has been run.
     */
    public static function isConnected(): bool
    {
        return Integration::github() !== null;
    }

    /**
     * @return list<Tool>
     */
    public static function tools(): array
    {
        if (! self::isConnected()) {
            return [];
        }

        return [
            resolve(ProjectStatus::class),
            resolve(FindWork::class),
            resolve(ReadIssue::class),
            resolve(ReadDoc::class),
            // The code itself, from her copy of each repo's default branch.
            resolve(CodeTree::class),
            resolve(CodeRead::class),
            resolve(CodeSearch::class),
            resolve(ListRepositories::class),
            resolve(LinkRepository::class),
            // These only propose: nothing reaches GitHub until the action service lets it.
            resolve(GitHubComment::class),
            // Trust is per repo, so for now it lives with the repos' tools.
            resolve(GrantTrust::class),
            resolve(RevokeTrust::class),
        ];
    }
}
