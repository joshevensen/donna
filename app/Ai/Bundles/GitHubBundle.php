<?php

namespace App\Ai\Bundles;

use App\Ai\Tools\FindWork;
use App\Ai\Tools\LinkRepository;
use App\Ai\Tools\ListRepositories;
use App\Ai\Tools\ProjectStatus;
use App\Ai\Tools\ReadDoc;
use App\Ai\Tools\ReadIssue;
use App\Models\Integration;
use Laravel\Ai\Contracts\Tool;

/**
 * Donna's GitHub tools: read-only, and all of them read her own synced
 * tables, never GitHub. They are a bundle because they are only wanted when
 * the talk turns to code: Donna passes a bundle's tools to the model
 * deferred, so their definitions cost nothing until it looks for them.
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
            resolve(ListRepositories::class),
            resolve(LinkRepository::class),
        ];
    }
}
