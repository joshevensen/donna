<?php

namespace App\Integrations\GitHub\Writes;

use App\Actions\ActionFailed;
use App\Actions\ActionUnclear;
use App\Integrations\GitHub\GitHub;
use App\Integrations\GitHub\Importer;
use App\Models\Action;
use App\Models\Repository;

/**
 * Adds or removes labels on an issue. Only labels from Orc's set, and only
 * ones that already exist in the repo: Donna never creates a label. GitHub
 * would create one that isn't there when asked to add it *(unverified)*, so
 * each is looked up in the repo first, when the change is proposed and
 * again just before it is made.
 */
class ChangeLabels extends Writer
{
    public function __construct(GitHub $github, Importer $importer, Access $access, private Labels $labels)
    {
        parent::__construct($github, $importer, $access);
    }

    public function stale(Action $action): ?string
    {
        return $this->gone($action) ?? $this->labels->outsideOrcsSet([...$action->payload['add'], ...$action->payload['remove']]);
    }

    public function execute(Action $action): array
    {
        $repository = $action->repository;
        $number = $action->payload['number'];

        foreach ($action->payload['add'] as $label) {
            if (! $this->labels->exists($repository, $label)) {
                throw new ActionFailed("The label \"{$label}\" doesn't exist in {$repository->displayName()} any more, and I never create one. Nothing was changed.");
            }
        }

        $added = [];
        $removed = [];

        try {
            if ($action->payload['add'] !== []) {
                $this->send($repository, 'POST', "/issues/{$number}/labels", ['labels' => $action->payload['add']]);
                $added = $action->payload['add'];
            }

            foreach ($action->payload['remove'] as $label) {
                // A 404 here means the label wasn't on the issue: already as asked, and nothing was removed.
                if ($this->send($repository, 'DELETE', "/issues/{$number}/labels/".rawurlencode($label), fine: [404])->successful()) {
                    $removed[] = $label;
                }
            }
        } catch (ActionFailed $failed) {
            $done = array_filter([
                $added === [] ? null : 'added '.implode(', ', $added),
                $removed === [] ? null : 'removed '.implode(', ', $removed),
            ]);

            // Part of it is on GitHub and part isn't: neither "done" nor "nothing happened".
            throw $done === [] ? $failed : new ActionUnclear('Only part of it went through ('.implode(', ', $done).'), then: '.$failed->getMessage());
        } finally {
            // GitHub answers a label change with the label list, which carries no `updated_at`.
            // So the issue is fetched again, and that is what goes into her copy.
            rescue(fn () => $this->refresh($repository, $number));
        }

        return ['url' => $this->target($action)?->url, 'added' => $added, 'removed' => $removed];
    }

    private function refresh(Repository $repository, int $number): void
    {
        $issue = $this->github->find($this->access->installation($repository), $this->path($repository)."/issues/{$number}");

        if ($issue !== null) {
            $this->importer->issue($repository, $issue);
        }
    }
}
