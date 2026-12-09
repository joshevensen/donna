<?php

namespace App\Catalog;

use App\Enums\Capability;
use App\Models\AiModel;

/**
 * What a capability's settings ask of a model that the model's own API
 * flags don't confirm. A switch changes only the model, so effort, output
 * format and the batch API stay as they are; the card warns rather than
 * guesses. Code over the flags the sync stored; nothing is called.
 */
class Warnings
{
    /**
     * @return list<string>
     */
    public static function for(AiModel $model, Capability $capability): array
    {
        $flags = $model->api_capabilities;

        if ($flags === null || $flags === []) {
            return ["Anthropic's API has reported no capability flags for {$model->name()}, so it can't be confirmed that it accepts {$capability->value}'s settings."];
        }

        $effort = $capability->settings()['effort'] ?? null;
        $warnings = [];

        if ($effort !== null && ! ((bool) ($flags['effort']['supported'] ?? false) && (bool) ($flags['effort'][$effort]['supported'] ?? false))) {
            $warnings[] = "{$model->name()} may not accept effort \"{$effort}\", which {$capability->value} uses: its API flags don't list it.";
        }

        // Tagging and extraction answer as structured output; extraction runs through the batch API.
        if ($capability !== Capability::Reply && ! (bool) ($flags['structured_outputs']['supported'] ?? false)) {
            $warnings[] = "{$model->name()} may not accept structured output, which {$capability->value} needs: its API flags don't list it.";
        }

        if ($capability === Capability::Extraction && ! (bool) ($flags['batch']['supported'] ?? false)) {
            $warnings[] = "{$model->name()} may not run in the batch API, which extraction uses: its API flags don't list it.";
        }

        return $warnings;
    }
}
