<?php

namespace App\Jobs;

use App\Enums\Capability;
use App\Enums\ExtractionRunStatus;
use App\Enums\MessageStatus;
use App\Extraction\Contracts\BatchClient;
use App\Extraction\ExtractionRequests;
use App\Models\ExtractionRun;
use App\Models\Message;
use App\Traces\TraceRecorder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;

/**
 * Once a day, sends everything said since the last extraction to the batch
 * API. The very first run reaches back to the first message.
 */
class StartExtraction implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [300, 1800];

    public function handle(BatchClient $batches, ExtractionRequests $requests, TraceRecorder $traces): void
    {
        if (ExtractionRun::query()->where('status', ExtractionRunStatus::Submitted)->exists()) {
            return;
        }

        $since = ExtractionRun::query()->where('status', ExtractionRunStatus::Applied)->max('window_end');

        // The last whole second, so nothing still being written falls between two windows.
        $until = now()->startOfSecond()->subSecond();

        // An exchange Donna is still answering waits for the next run, whole.
        $answering = Message::query()->where('status', MessageStatus::Pending)->min('created_at');

        if ($answering !== null) {
            $until = $until->min(Carbon::parse($answering)->subSecond());
        }

        // What was said in eval mode is never extraction input.
        $messages = Message::query()
            ->complete()
            ->outsideEval()
            ->when($since, fn ($query) => $query->where('created_at', '>', $since))
            ->where('created_at', '<=', $until)
            ->oldest('id')
            ->get();

        if ($messages->isEmpty()) {
            return;
        }

        $batch = $requests->for($messages);

        $run = ExtractionRun::create([
            'window_start' => $since ?? $messages->first()->created_at,
            'window_end' => $until,
            'batch_id' => $batches->submit($batch),
            'status' => ExtractionRunStatus::Submitted,
        ]);

        $traces->batchSubmitted($run, Capability::Extraction->model()->provider, $batch);
    }
}
