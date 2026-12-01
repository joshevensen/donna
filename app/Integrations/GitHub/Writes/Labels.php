<?php

namespace App\Integrations\GitHub\Writes;

use App\Actions\ActionFailed;
use App\Code\SyncedText;
use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Orc;
use App\Models\Repository;
use Illuminate\Support\Str;
use Throwable;

/**
 * Which labels Donna may put on an issue: only ones from the set Orc
 * defines, and only ones that already exist in the repo. She never creates
 * one. Asked when a label change is proposed, and again just before it is made.
 */
class Labels
{
    public function __construct(private GitHub $github, private Access $access) {}

    /**
     * A sentence when any of the labels isn't one Orc defines, or null when all are.
     *
     * @param  list<string>  $labels
     */
    public function outsideOrcsSet(array $labels): ?string
    {
        $set = array_keys(Orc::publishedLabels());

        if ($set === []) {
            return "Orc hasn't defined any labels yet, so there is nothing I can apply.";
        }

        $outside = array_values(array_filter($labels, fn (string $label): bool => ! in_array(mb_strtolower($label), array_map(mb_strtolower(...), $set), true)));

        // The set's names come from a synced README: one line, bounded, and unable to pass for anything else.
        $names = SyncedText::inline(Str::limit(implode(', ', array_slice($set, 0, 30)), 400));

        return $outside === [] ? null : (count($outside) === 1 ? "\"{$outside[0]}\" isn't" : '"'.implode('", "', $outside).'" aren\'t')
            ." in the set of labels Orc defines ({$names}). I only apply those.";
    }

    /**
     * Whether a label exists in the repo, asked of GitHub now: syncing
     * every repo's labels would only go stale. A read, so nothing is sent
     * that changes anything.
     *
     * @throws ActionFailed When GitHub can't be asked.
     */
    public function exists(Repository $repository, string $label): bool
    {
        try {
            return $this->github->find(
                $this->access->installation($repository),
                '/repos/'.rawurlencode($repository->owner).'/'.rawurlencode($repository->name).'/labels/'.rawurlencode($label),
            ) !== null;
        } catch (Throwable) {
            throw new ActionFailed("I couldn't reach GitHub to check the label \"{$label}\". Nothing was changed; ask me again in a moment.");
        }
    }
}
