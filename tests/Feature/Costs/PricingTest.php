<?php

use App\Costs\CostRecorder;
use App\Costs\Pricing;
use App\Enums\CostPurpose;
use App\Models\AiModel;
use Illuminate\Support\Facades\Exceptions;

it('prices uncached input, cache writes, cache reads and output at their own rates', function () {
    // 10,000 prompt tokens: 6,000 read from cache, 1,000 written, 3,000 uncached.
    $usd = (new Pricing)->price(
        'claude-sonnet-5-5',
        inputTokens: 10_000,
        outputTokens: 2_000,
        cacheReadTokens: 6_000,
        cacheWriteTokens: 1_000,
    );

    // 3,000 × $2 + 1,000 × $2.50 + 6,000 × $0.10 + 2,000 × $10, per million.
    expect($usd)->toBe('0.029100');
});

it('prices the one-hour part of cache writes at the higher rate', function () {
    // 1,000 written: 400 on the five-minute cache, 600 on the one-hour cache.
    $usd = (new Pricing)->price(
        'claude-sonnet-5-5',
        inputTokens: 1_000,
        outputTokens: 0,
        cacheWriteTokens: 1_000,
        cacheWriteOneHourTokens: 600,
    );

    // 400 × $2.50 + 600 × $4, per million.
    expect($usd)->toBe('0.003400');
});

it('halves token cost for batched calls', function () {
    $usd = (new Pricing)->price('claude-sonnet-5-5', inputTokens: 100_000, outputTokens: 10_000, batched: true);

    expect($usd)->toBe('0.150000');
});

it('adds a flat charge for each web search', function () {
    $usd = (new Pricing)->price('claude-sonnet-5-5', inputTokens: 1_000, outputTokens: 0, webSearchRequests: 3);

    expect($usd)->toBe('0.032000');
});

it('prices a prompt on the long-context card only once it passes the threshold', function (int $inputTokens, string $expected) {
    $usd = (new Pricing)->price('claude-haiku-5-5', inputTokens: $inputTokens, outputTokens: 1_000);

    expect($usd)->toBe($expected);
})->with([
    'at the threshold' => [100_000, '0.010500'],
    'over the threshold' => [200_000, '0.102500'],
]);

it('prices a dated model ID as its undated entry', function () {
    $pricing = new Pricing;

    // The two Sonnets differ only in their cache-read rate.
    expect($pricing->price('claude-sonnet-5-5-20261001', 1_000_000, 0, cacheReadTokens: 1_000_000))->toBe('0.100000')
        ->and($pricing->price('claude-sonnet-5-20260601', 1_000_000, 0, cacheReadTokens: 1_000_000))->toBe('0.200000');
});

// Story 3: the price is Josh's, from the catalog; only what isn't in it (Voyage) is priced from config.
it('prices a chat model from the catalog, and a model outside it from config', function () {
    AiModel::query()->where('model_id', 'claude-sonnet-5-5')->update(['input' => 3.00]);

    expect((new Pricing)->price('claude-sonnet-5-5', 1_000_000, 0))->toBe('3.000000')
        ->and((new Pricing)->price('voyage-4', 1_000_000, 0))->toBe('0.060000');
});

// Story 3: a call on a model with no price (not in the catalog, or not priced yet) still happened.
it('records a call on a model without a price at $0 and reports it', function (string $model) {
    Exceptions::fake();
    AiModel::factory()->proposed()->create(['model_id' => 'claude-new-6']);

    $cost = app(CostRecorder::class)->record(CostPurpose::Reply, 'anthropic', $model, 1_000, 1_000);

    expect($cost->usd)->toBe('0.000000');
    Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), $model));
})->with(['not in the catalog' => 'some-other-model', 'not priced yet' => 'claude-new-6']);
