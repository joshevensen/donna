<?php

namespace App\Ai\Bundles;

use App\Ai\Tools\CodeTaskCreate;
use App\Ai\Tools\CodeTaskGo;
use App\Ai\Tools\CodeTaskList;
use App\Ai\Tools\CodeTaskRead;
use App\Ai\Tools\CodeTaskReady;
use App\Ai\Tools\CodeTaskStop;
use App\Ai\Tools\CodeTaskUpdate;
use App\Models\Message;
use Laravel\Ai\Contracts\Tool;

/**
 * Donna's Code Task tools: writing specs with Josh, and the queue. Every
 * Code Task lives in a synced repository, so they are offered once GitHub
 * is connected, deferred like the GitHub bundle's.
 *
 * Ready, go and stop are Josh's word: permanent-tier actions that wait for
 * his tap when the reply read outside text, and are never offered for trust.
 */
class CodeTaskBundle
{
    /**
     * @param  Message  $reply  The reply being written.
     * @return list<Tool>
     */
    public static function tools(Message $reply): array
    {
        if (! GitHubBundle::isConnected()) {
            return [];
        }

        $writing = ['reply' => $reply];

        return [
            resolve(CodeTaskList::class),
            resolve(CodeTaskRead::class, $writing),
            resolve(CodeTaskCreate::class, $writing),
            resolve(CodeTaskUpdate::class, $writing),
            resolve(CodeTaskReady::class),
            resolve(CodeTaskGo::class),
            resolve(CodeTaskStop::class),
        ];
    }
}
