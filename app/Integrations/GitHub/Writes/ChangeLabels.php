<?php

namespace App\Integrations\GitHub\Writes;

use App\Actions\ActionFailed;
use App\Integrations\GitHub\Orc;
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
    public function stale(Action $action): ?string
    {
        return $this->gone($action) ?? $this->outsideOrcsSet([...$action->payload['add'], ...$action->payload['remove']]);
    }

    public function execute(Action $action): array
    {
        $repository = $action->repository;
        $number = $action->payload['number'];

        foreach ($action->payload['add'] as $label) {
            if (! $this->exists($repository, $label)) {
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
                // A 404 here means the label wasn't on the issue: already as asked.
                $this->send($repository, 'DELETE', "/issues/{$number}/labels/".rawurlencode($label), fine: [404]);
                $removed[] = $label;
            }
        } catch (ActionFailed $failed) {
            $done = array_filter([
                $added === [] ? null : 'added '.implode(', ', $added),
                $removed === [] ? null : 'removed '.implode(', ', $removed),
            ]);

            throw $done === [] ? $failed : new ActionFailed('Only part of it went through ('.implode(', ', $done).'), then: '.$failed->getMessage());
        } finally {
            // GitHub answers a label change with the label list, which carries no `updated_at`.
            // So the issue is fetched again, and that is what goes into her copy.
            rescue(fn () => $this->refresh($repository, $number));
        }

        return ['url' => $this->target($action)?->url, 'added' => $added, 'removed' => $removed];
    }

    /**
     * Whether a label exists in the repo, asked of GitHub now.
     */
    public function exists(Repository $repository, string $label): bool
    {
        return $this->github->find($this->access->installation($repository), $this->path($repository).'/labels/'.rawurlencode($label)) !== null;
    }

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

        return $outside === [] ? null : (count($outside) === 1 ? "\"{$outside[0]}\" isn't" : '"'.implode('", "', $outside).'" aren\'t')
            .' in the set of labels Orc defines ('.implode(', ', $set).'). I only apply those.';
    }

    private function refresh(Repository $repository, int $number): void
    {
        $issue = $this->github->find($this->access->installation($repository), $this->path($repository)."/issues/{$number}");

        if ($issue !== null) {
            $this->importer->issue($repository, $issue);
        }
    }
}
