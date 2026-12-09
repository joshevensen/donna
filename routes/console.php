<?php

use App\Evals\Jobs\FindEvalCandidates;
use App\Evals\Jobs\StartWeeklyEvals;
use App\Integrations\GitHub\Jobs\CatchUp;
use App\Integrations\GitHub\Jobs\SweepDeletions;
use App\Jobs\EmbedMissing;
use App\Jobs\FireCodeRuns;
use App\Jobs\PollExtractions;
use App\Jobs\ReportStalledRuns;
use App\Jobs\StartExtraction;
use App\Models\RetrievalSnapshot;
use App\Models\Trace;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Daily extraction
|--------------------------------------------------------------------------
|
| While Josh sleeps, the day's conversation goes to the batch API. Batches
| take anywhere from minutes to a day, so a second job checks in on them.
|
*/

Schedule::job(new StartExtraction)
    ->dailyAt(config('donna.extraction.at'))
    ->timezone(config('donna.timezone'));

Schedule::job(new PollExtractions)
    ->cron('*/'.config('donna.extraction.poll_minutes').' * * * *')
    ->withoutOverlapping(30);

/*
|--------------------------------------------------------------------------
| Self-healing
|--------------------------------------------------------------------------
|
| Anything saved while the embeddings API was down gets its vector here.
|
*/

Schedule::job(new EmbedMissing)->hourly();

/*
|--------------------------------------------------------------------------
| GitHub
|--------------------------------------------------------------------------
|
| Webhooks keep Donna's copy of the repos current. The hourly catch-up is
| the net under them: GitHub doesn't redeliver a webhook that was missed.
| A deletion doesn't show up as an update, so once a week everything is
| compared. Both do nothing until `donna:github` has been run.
|
*/

Schedule::job(new CatchUp)->hourlyAt(17);

Schedule::job(new SweepDeletions)->weeklyOn(0, '04:30')->timezone(config('donna.timezone'));

/*
|--------------------------------------------------------------------------
| Code runs
|--------------------------------------------------------------------------
|
| Runs start when a task becomes startable. This is the net under that: a
| fire nothing claimed is sent again (backing off to hourly), and a free
| repository with an eligible task that nothing fired gets a run (nothing
| fires until `donna:claude-code` has been run). A stalled run is reported.
|
*/

Schedule::job(new FireCodeRuns)->everyFifteenMinutes();

// A run with no push or PR activity for DONNA_CODE_STALL_HOURS is reported to Josh, once.
Schedule::job(new ReportStalledRuns)->everyFifteenMinutes();

/*
|--------------------------------------------------------------------------
| Evals
|--------------------------------------------------------------------------
|
| Each morning, what happened yesterday is looked over for outputs worth
| Josh's review; he sees them when he next types /eval. Once a week the
| set is replayed on the models Donna uses, on the `evals` queue, and the
| table is posted into the chat.
|
*/

Schedule::job(new FindEvalCandidates)
    ->dailyAt(config('donna.evals.find_at'))
    ->timezone(config('donna.timezone'));

Schedule::job(new StartWeeklyEvals)
    ->weeklyOn(config('donna.evals.weekly_day'), config('donna.evals.weekly_at'))
    ->timezone(config('donna.timezone'));

/*
|--------------------------------------------------------------------------
| Model catalog
|--------------------------------------------------------------------------
|
| Once a day the catalog is brought in line with Anthropic's list: a new
| model is proposed to Josh, and one Donna uses that is being retired is
| news for him. It never changes what she runs on.
|
*/

Schedule::command('donna:models:sync')
    ->dailyAt(config('donna.catalog.sync_at'))
    ->timezone(config('donna.timezone'));

/*
|--------------------------------------------------------------------------
| Housekeeping
|--------------------------------------------------------------------------
|
| Traces hold whole prompts, and webhook deliveries are a log, not memory;
| anything past its retention window goes.
|
*/

Schedule::command('model:prune', ['--model' => [Trace::class, RetrievalSnapshot::class, WebhookDelivery::class]])->daily();
