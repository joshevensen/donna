<?php

namespace App\Costs;

use App\Enums\CostPurpose;
use App\Models\Cost;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * The one place a Cost row is written. Every model call ends up here once,
 * and so does every code run.
 */
class CostRecorder
{
    public function __construct(private Pricing $pricing) {}

    /**
     * Record one model call.
     *
     * A model without a price (not yet priced in the catalog, or in neither
     * the catalog nor config) is still recorded (the call happened) at $0,
     * and reported so its price gets entered.
     */
    public function record(
        CostPurpose $purpose,
        string $provider,
        string $model,
        int $inputTokens,
        int $outputTokens = 0,
        int $cacheReadTokens = 0,
        int $cacheWriteTokens = 0,
        int $webSearchRequests = 0,
        bool $batched = false,
        ?Model $trigger = null,
        int $cacheWriteOneHourTokens = 0,
    ): Cost {
        $usd = $this->pricing->price(
            $model, $inputTokens, $outputTokens, $cacheReadTokens, $cacheWriteTokens, $webSearchRequests, $batched, $cacheWriteOneHourTokens,
        );

        if ($usd === null) {
            report(new RuntimeException("No price for model [{$model}]; recorded its cost as \$0. Tell Donna its price."));
        }

        return Cost::create([
            'purpose' => $purpose,
            'provider' => $provider,
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cache_read_tokens' => $cacheReadTokens,
            'cache_write_tokens' => $cacheWriteTokens,
            'web_search_requests' => $webSearchRequests,
            'batched' => $batched,
            'usd' => $usd ?? '0',
            'trigger_type' => $trigger?->getMorphClass(),
            'trigger_id' => $trigger?->getKey(),
        ]);
    }

    /**
     * Record a code run when it claims its task. Nothing reports a cloud
     * run's tokens or dollars, so it has none and `usd` is 0; its duration
     * is filled in when the run reports that it finished or got stuck.
     */
    public function run(Model $task): Cost
    {
        return Cost::create([
            'purpose' => CostPurpose::CodeRun,
            'provider' => 'claude-code',
            'model' => 'claude-code',
            'usd' => '0',
            'trigger_type' => $task->getMorphClass(),
            'trigger_id' => $task->getKey(),
        ]);
    }

    /**
     * The run that claimed this task at that moment reported its end: how long it took.
     */
    public function runEnded(Model $task, CarbonInterface $claimedAt): void
    {
        Cost::query()
            ->where('purpose', CostPurpose::CodeRun)
            ->where('trigger_type', $task->getMorphClass())
            ->where('trigger_id', $task->getKey())
            ->where('created_at', '>=', $claimedAt->copy()->subSecond())
            ->whereNull('duration_seconds')
            ->update(['duration_seconds' => max(0, (int) $claimedAt->diffInSeconds(now())), 'updated_at' => now()]);
    }
}
