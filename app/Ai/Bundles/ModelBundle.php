<?php

namespace App\Ai\Bundles;

use App\Ai\Tools\CapabilitySet;
use App\Ai\Tools\ModelFit;
use App\Ai\Tools\ModelHistory;
use App\Ai\Tools\ModelPrice;
use App\Ai\Tools\Models;
use App\Ai\Tools\ModelSet;
use Laravel\Ai\Contracts\Tool;

/**
 * Donna's model catalog tools: reading it, Josh's prices and decisions on
 * where a model may be tried, setting a capability's model, margin and
 * floor on his word, and the history of what changed. Wanted only when the
 * talk turns to her models, so they are deferred like the GitHub bundle's.
 *
 * Every one goes through the action service. Setting a model on his word
 * runs at once (and waits for his tap if the reply read outside text); a
 * switch Donna suggests herself is never made here, only proposed by the
 * switch rule after an eval run.
 */
class ModelBundle
{
    /**
     * @return list<Tool>
     */
    public static function tools(): array
    {
        return [
            resolve(Models::class),
            resolve(ModelPrice::class),
            resolve(ModelFit::class),
            resolve(ModelSet::class),
            resolve(CapabilitySet::class),
            resolve(ModelHistory::class),
        ];
    }
}
