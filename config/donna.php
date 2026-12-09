<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Josh's Timezone
    |--------------------------------------------------------------------------
    |
    | Dates Donna sees, the daily extraction schedule, and "this month" in the
    | cost report are all in this timezone. Storage stays UTC.
    |
    */

    'timezone' => env('DONNA_TIMEZONE', 'America/Chicago'),

    /*
    |--------------------------------------------------------------------------
    | The One User
    |--------------------------------------------------------------------------
    |
    | Seeded on first deploy. There is no password: the web app signs in with
    | a code emailed to this address. API clients use the Sanctum tokens
    | `donna:token` prints. No other address can sign in.
    |
    */

    'user' => [
        'name' => env('DONNA_USER_NAME', 'Josh'),
        'email' => env('DONNA_USER_EMAIL', 'josh@heydonna.app'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Signing In
    |--------------------------------------------------------------------------
    |
    | A sign-in code and its link work once, for `code_minutes`, and die after
    | `max_attempts` wrong guesses. A web session lasts SESSION_LIFETIME
    | minutes from its last use, and never longer than `session_max_days`
    | from sign-in, however much it is used.
    |
    */

    'login' => [
        'code_minutes' => 10,
        'max_attempts' => 5,
        'session_max_days' => (int) env('DONNA_SESSION_MAX_DAYS', 90),

        // How long the "Sign out everywhere" link in the new-sign-in email works.
        'revoke_link_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Web Push
    |--------------------------------------------------------------------------
    |
    | The VAPID keys that identify this server to browsers' push services
    | (`php artisan webpush:vapid --show` makes a pair). Without them push is
    | off and everything else works. A reply is only pushed when the app has
    | not polled within `open_seconds`: if it has, Josh is looking at it.
    |
    */

    'push' => [
        'vapid' => [
            'subject' => env('VAPID_SUBJECT'),
            'public_key' => env('VAPID_PUBLIC_KEY'),
            'private_key' => env('VAPID_PRIVATE_KEY'),
        ],
        'open_seconds' => 15,
        'body_characters' => 140,

        // The push services a subscription may point at: Apple, Google (Chrome),
        // Mozilla and Microsoft (Edge). The server posts to whatever address a
        // subscription holds, so it only accepts ones that are really push services.
        'services' => [
            'push.apple.com',
            'fcm.googleapis.com',
            'push.services.mozilla.com',
            'notify.windows.com',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | One entry per job. The embedding dimensions are also baked into the
    | vector columns, so changing them needs a migration and a re-embed.
    |
    */

    'models' => [
        'reply' => [
            'provider' => 'anthropic',
            'model' => env('DONNA_REPLY_MODEL', 'claude-sonnet-5-5'),
            'effort' => env('DONNA_REPLY_EFFORT', 'medium'),
            'max_tokens' => 16000,
            'max_steps' => 8,

            // How long Anthropic keeps her system prompt cached. Josh's messages
            // are often more than five minutes apart, so a five-minute cache
            // was rewritten on most replies. A one-hour write costs 2x input
            // instead of 1.25x, and every read inside the hour is 0.1x. Use
            // '5m' to go back.
            'cache_ttl' => '1h',

            // Seconds allowed for one model call, and for the whole reply.
            'timeout' => 120,
            'job_timeout' => 600,

            // Anthropic's server-side fallback retries some declined requests on
            // another model. It is a beta; turn it off here if it ever changes.
            'refusal_fallback' => (bool) env('DONNA_REFUSAL_FALLBACK', true),
        ],

        'tagging' => [
            'provider' => 'anthropic',
            'model' => env('DONNA_TAGGING_MODEL', 'claude-haiku-5-5'),
            'effort' => 'low',
            'max_tokens' => 2000,
            'timeout' => 60,
        ],

        'extraction' => [
            'provider' => 'anthropic',
            'model' => env('DONNA_EXTRACTION_MODEL', 'claude-sonnet-5-5'),
            'effort' => 'medium',
            'max_tokens' => 32000,
        ],

        'embedding' => [
            'provider' => 'voyageai',
            'model' => env('DONNA_EMBEDDING_MODEL', 'voyage-4'),
            'dimensions' => 1024,
        ],
    ],

    'web_search' => [
        'max_uses' => 5,
    ],

    /*
    | Web fetch reads a page Josh links (or one a search turned up). It costs
    | only tokens, so the cap on page size is what keeps a reply cheap.
    */
    'web_fetch' => [
        'max_uses' => 10,
        'max_content_tokens' => 20_000,
    ],

    /*
    | Every model call is traced (request, response, tool calls) for tuning
    | her by query. Traces hold whole prompts, so they are pruned after this.
    */
    'traces' => [
        'keep_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Context Assembly
    |--------------------------------------------------------------------------
    |
    | Every count and threshold the ContextBuilder uses. Token budgets are
    | estimated at four characters per token; they cap prompt size, not cost.
    |
    */

    'context' => [
        'recent_messages' => 20,
        'recent_token_budget' => 8000,
        'memory_token_budget' => 10000,

        'search_candidates' => 40,
        'rrf_k' => 60,
        'related_messages' => 12,
        'related_facts' => 20,
        'project_boost' => 0.01,

        'people_top_facts' => 5,
        'nearest_topics' => 5,
        'topic_max_distance' => 0.6,
        'stale_topic_days' => 14,
        'mention_windows' => [7, 30, 90],

        // "What I looked at": how many context items a reply lists, and how
        // many of those places are kept for people and topics.
        'sources' => 8,
        'sources_named' => 2,

        'recall_limit' => 15,
        'what_i_know_limit' => 50,

        // Files: how far back a file stays "in play", and how many chunks of
        // kept files a message is given.
        'files_in_play_messages' => 20,
        'related_chunks' => 4,

        // A chunk further than this from the message (cosine distance) isn't
        // a match by meaning. Loosen it if she misses files she should find.
        // Synced repo text (docs, issues, pull requests, comments) uses the same floor.
        'chunk_max_distance' => 0.6,
        'related_sources' => 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | Files
    |--------------------------------------------------------------------------
    |
    | The limits on what Josh can attach (the web app enforces the same two),
    | how much of a file goes into a prompt, and how kept files are chunked.
    | Token counts are estimates at four characters each.
    |
    */

    'files' => [
        'max_kilobytes' => 10240,
        'max_per_message' => 5,
        'uploads_per_minute' => 30,

        // GET /files: working files newer than this are listed; older ones are found with ?q=.
        'recent_days' => 30,
        'list_limit' => 100,

        // The viewer is sent this much of a long file, and this many rows of a CSV.
        // A markdown file over the limit can't be edited by hand.
        'viewer_bytes' => 500_000,
        'viewer_rows' => 200,

        // An attached text file under this goes into the prompt whole; a larger
        // one goes in as an outline and she reads or queries the rest.
        'inline_tokens' => 6000,
        'outline_lines' => 12,
        'outline_rows' => 5,
        'outline_tokens' => 1500,
        'read_tokens' => 6000,

        // The diff of Josh's own edits that Donna is shown.
        'diff_tokens' => 1500,
        'diff_cells' => 250_000,

        // Images are shown to the model as a smaller copy made on upload: no
        // longer than the model reads them at, and under its size limit.
        'preview' => [
            'long_edge' => 1568,
            'quality' => 82,
            'skip_under_bytes' => 400_000,
            'max_pixels' => 60_000_000,
        ],
        'model_image_bytes' => 3_500_000,
        'model_image_pixels' => 8000,

        // Everything shown to the model in one call travels as base64 in one
        // request, which has a size limit. Past this, a file isn't sent and
        // she is told to look at it on its own.
        'model_request_bytes' => 24_000_000,

        // A PDF with fewer letters per page than this is treated as a scan,
        // and shown to the model as pages when it has no more pages than this.
        'pdf_text_per_page' => 20,
        'model_pdf_pages' => 100,
        'pdftotext_seconds' => 30,

        // view_file: how many times she may look in one reply.
        'looks_per_reply' => 2,

        // list_files puts at most this many cards under a reply.
        'cards_per_reply' => 10,
        'query_rows' => 50,
        'query_rows_max' => 200,

        // Archive Memory.
        'chunk_tokens' => 800,
        'csv_chunk_rows' => 2000,
        'embed_batch' => 32,
    ],

    /*
    |--------------------------------------------------------------------------
    | Actions and trust
    |--------------------------------------------------------------------------
    |
    | Everything Donna changes goes through the action service and into the
    | `actions` log. What she does outside herself waits for Josh's tap until
    | he has approved `trust_after` of that kind in a row, as written, in
    | that repo. At most `max_pending` approvals can wait at once, so text
    | she reads can't bury the real ones. An action still marked as running
    | after `settle_after_minutes` was cut off partway: it is closed as
    | "unknown", never sent again.
    |
    */

    'actions' => [
        'trust_after' => 10,
        'max_pending' => 20,

        // The most she does outside herself without asking in one reply, where she is
        // trusted. Past it the rest wait for a tap.
        'autonomous_per_reply' => 5,
        'settle_after_minutes' => 10,

        // What Josh declined lately is told to her each turn, so she doesn't propose it again.
        'declined_days' => 7,
        'declined_shown' => 5,

        // How much of a waiting draft she is shown each turn, so she can reword it when asked.
        'draft_characters' => 1500,
    ],

    /*
    |--------------------------------------------------------------------------
    | GitHub
    |--------------------------------------------------------------------------
    |
    | Donna reads Josh's repos through a GitHub App whose ID, private key and
    | webhook secret are stored encrypted in the database by `donna:github`,
    | never here. Anyone can install a public App, so `accounts` is what
    | keeps a stranger's repos out: an installation on any other account is
    | recorded as ignored and never synced. Josh's own account comes first;
    | its repos are shown by their bare name.
    |
    */

    'github' => [
        'accounts' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('DONNA_GITHUB_ACCOUNTS', 'joshevensen,ptrnformat'))))),

        'api' => 'https://api.github.com',

        'timeout' => 30,

        // Stop asking when this few requests are left in the hour, and carry
        // on after the reset. An installation gets at least 5,000 an hour.
        'rate_limit_floor' => 100,

        // The hourly catch-up asks for everything updated since the last
        // sync, less this, so nothing falls between two runs.
        'catch_up_overlap_minutes' => 10,

        // A doc larger than this is listed with a note and not stored.
        'document_max_bytes' => 500_000,

        // Webhook deliveries are a log, not memory.
        'keep_deliveries_days' => 30,

        // A repo with no project is worth proposing one for only while it is being worked on.
        'unlinked_repo_days' => 90,

        // What the tools and the web app show at once.
        'closed_per_page' => 50,
        'find_limit' => 30,
        'find_limit_max' => 100,
        'read_tokens' => 6000,
        'comment_tokens' => 600,

        // How many source chunks one embedding run fills, in batches of `files.embed_batch`.
        'embed_batches_per_run' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Code work
    |--------------------------------------------------------------------------
    |
    | Code Tasks Josh marks ready are built by Claude Code cloud runs, which
    | Donna starts through a scheduled task's API trigger. Its fire URL and
    | token are a Credential (`donna:claude-code`), never here. `runs` is how
    | many repositories build at once; a fire that nothing claimed within
    | `unclaimed_minutes` is fired again, and after `fires_before_backoff`
    | of those only every `backoff_minutes`.
    |
    | Donna keeps a shallow working copy of every synced repository in
    | `working_copies`, outside anything served, and reads it with her code
    | tools. Dependency folders are never read.
    |
    */

    'code' => [
        'runs' => max(1, (int) env('DONNA_CODE_RUNS', 2)),
        'stall_hours' => (float) env('DONNA_CODE_STALL_HOURS', 2),
        'unclaimed_minutes' => 15,
        'fires_before_backoff' => 3,
        'backoff_minutes' => 60,

        // How many untold Code Task notes go into one reply; the rest wait for the next.
        'news_shown' => 10,

        // One POST of a mockup set or a run's screenshots, each file up to `files.max_kilobytes`.
        'files_per_upload' => 30,

        'claude_code' => [
            'version' => '2023-06-01',
            'beta' => 'experimental-cc-routine-2026-04-01',
            'timeout' => 30,
        ],

        'working_copies' => storage_path('app/code'),
        'git_timeout' => 300,
        'skipped_folders' => [
            '.git', 'node_modules', 'vendor', 'bower_components', 'jspm_packages', 'Pods', 'Carthage',
            '.venv', 'venv', '__pycache__', '.bundle', '.build', 'DerivedData',
        ],
        'tree_entries' => 400,
        'read_lines' => 400,
        'read_bytes' => 60_000,
        'search_matches' => 50,
        'search_line_characters' => 300,
        'search_timeout' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Topic Tagging
    |--------------------------------------------------------------------------
    */

    'tagging' => [
        'candidate_topics' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Daily Extraction
    |--------------------------------------------------------------------------
    |
    | Runs at `at` in Josh's timezone. Facts under `min_confidence` are still
    | saved with their confidence, so Donna can confirm them when they come up.
    |
    */

    'extraction' => [
        'at' => '03:00',
        'poll_minutes' => 10,
        'related_facts_per_request' => 60,
        'min_confidence' => 0.6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Evals
    |--------------------------------------------------------------------------
    |
    | The eval set: cases found from what happened each day, replayed every
    | week against the models above, and scored by code where code can check
    | it and by the judge where judgment is needed. The judge is a different,
    | stronger model than any it scores. Every value here is tuned after the
    | first runs; none is a secret, so none is in the environment.
    |
    */

    'evals' => [
        // The weekly run, in Josh's timezone: 0 is Sunday.
        'weekly_day' => 0,
        'weekly_at' => '05:00',

        // Candidates are found daily, after the night's extraction.
        'find_at' => '06:00',
        'look_back_hours' => 48,

        // At most this many new candidates a week, the strongest signals first; the rest are dropped.
        'candidates_per_week' => 15,
        // A candidate Josh hasn't reviewed in this long is dropped.
        'candidate_days' => 21,

        // Josh's next message counts as saying the same thing again when it is this close in
        // meaning (cosine similarity) and comes within this many minutes of her reply.
        'rephrase_similarity' => 0.85,
        'rephrase_minutes' => 10,

        // A reply split into more bubbles than this, or with a bubble under this many words, is odd.
        'odd_split_bubbles' => 5,
        'odd_split_words' => 3,

        // How many tagging and extraction outputs are sampled each day, and how much more likely
        // an exchange that started a new topic is to be picked.
        'sampled_per_day' => 1,
        'new_topic_weight' => 3,

        'judge' => [
            'model' => 'claude-opus-5-5',
            'effort' => 'medium',
            'max_tokens' => 4000,
            'timeout' => 120,
        ],

        // A replay is one request with no tool run; extraction's are large. Under the job's 600 seconds, so a slow one fails its result, not the run.
        'replay_timeout' => 540,

        // A weekly score this much lower than the last run's (as a share of it) is pushed to Josh.
        'drop_threshold' => 0.10,

        // Blind pairs queued after a run (the most moved, then some at random), and how
        // long one waits for a pick before it is dropped.
        'pairs_per_run' => 8,
        'pairs_random' => 2,
        'pair_days' => 14,

        // The judge is shown as untrusted when it agrees with fewer than this share of
        // Josh's last `judge_picks` picks, once there are at least `judge_min_picks`.
        'judge_floor' => 0.7,
        'judge_picks' => 30,
        'judge_min_picks' => 5,

        // How many cases the report lists as having moved most.
        'moved_shown' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    |
    | USD per million tokens, from Anthropic's and Voyage's pricing pages as of
    | November 2026. Cache writes use the 5-minute rate (1.25x input). A model
    | ID reported with a date suffix matches its undated entry.
    |
    | `long_context` applies the higher card to a whole request whose prompt
    | (input including cache reads and writes) exceeds the threshold.
    |
    */

    'pricing' => [
        'batch_discount' => 0.5,
        'web_search_per_request' => 0.01,

        'models' => [
            // The eval judge: the strongest model, where quality matters more than price.
            'claude-opus-5-5' => [
                'input' => 4.00,
                'cache_write' => 5.00,
                'cache_write_1h' => 8.00,
                'cache_read' => 0.20,
                'output' => 20.00,
            ],

            'claude-sonnet-5-5' => [
                'input' => 2.00,
                'cache_write' => 2.50,
                'cache_write_1h' => 4.00,
                'cache_read' => 0.10,
                'output' => 10.00,
            ],

            // Where Sonnet 5.5's server-side refusal fallback can land.
            'claude-sonnet-5' => [
                'input' => 2.00,
                'cache_write' => 2.50,
                'cache_write_1h' => 4.00,
                'cache_read' => 0.20,
                'output' => 10.00,
            ],

            'claude-haiku-5-5' => [
                'input' => 0.10,
                'cache_write' => 0.125,
                'cache_write_1h' => 0.20,
                'cache_read' => 0.01,
                'output' => 0.50,
                'long_context' => [
                    'threshold' => 100_000,
                    'input' => 0.50,
                    'cache_write' => 0.625,
                    'cache_write_1h' => 1.00,
                    'cache_read' => 0.05,
                    'output' => 2.50,
                ],
            ],

            // The first 200M tokens are free; priced at list so the number
            // stays honest once the free tier runs out.
            'voyage-4' => [
                'input' => 0.06,
                'cache_write' => 0.0,
                'cache_read' => 0.0,
                'output' => 0.0,
            ],
        ],
    ],

];
