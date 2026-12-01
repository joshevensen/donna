# Operating Donna

What to keep an eye on once she is running.

## Updating her

Pushing to `main` ships it, if you turned on "deploy on push" ([forge-site.md](forge-site.md)). Otherwise press Deploy in Forge. A deploy installs and builds the web app, runs migrations, re-seeds anything missing without touching what she has learned, rebuilds the config cache and restarts the worker.

The build (`npm ci` and `npm run build`) is the heaviest thing the droplet does. If deploys start taking minutes, or die partway with `Killed`, the droplet is short of memory: see "Resizing the server". A failed deploy never goes live.

An open web app picks up a new version the next time it is reloaded or reopened. Nothing forces it.

## Signing in, and staying signed in

- You sign in with a code emailed to `DONNA_USER_EMAIL` ([mail.md](mail.md)). No other address can sign in, and there is no password.
- **If the email doesn't come**, `php8.4 artisan donna:login` on the server prints a code and a link that work once, for 10 minutes.
- A device stays signed in for 30 days after you last used it (`SESSION_LIFETIME`), and at most 90 days in a row however much you use it (`DONNA_SESSION_MAX_DAYS`). When it ends, the app goes to the sign-in form and keeps whatever you were typing.
- Every sign-in sends you a "New sign-in to Donna" email naming the device, the time and the IP address. If one arrives that wasn't you, press **Sign out everywhere** in it.

## A lost or stolen device

Any one of these signs every browser and phone out and turns off all their notifications:

- Tell her "sign me out everywhere" and tap the button she gives you, or type `/settings` and press **Sign out everywhere**.
- Press **Sign out everywhere** in any "New sign-in to Donna" email from the last 7 days. It works from any device, signed in or not.

Then sign in again on the devices you still have, and turn notifications back on ([web-push.md](web-push.md)).

API tokens made with `donna:token` are separate and are **not** revoked by any of that. If the lost device held one, revoke them all on the server and make new ones with `donna:token`:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan tinker --execute 'App\Models\Person::josh()->user->tokens()->delete();'
```

## Files and what they cost to keep

- **Nothing is deleted automatically.** Every file you attach stays, kept or not. So does every version of every text file, and every upload you removed from the input before sending. Asking Donna to delete a file only hides it; she can bring it back.
- **Where it adds up.** Text and its versions are in the database, which is on the droplet's disk: a 100 KB plan edited 50 times is 5 MB. Original PDFs and images are in the Space ([storage.md](storage.md)), where the base plan covers 250 GB *(unverified: DigitalOcean's current Spaces pricing)*. At 10 MB a file it takes thousands of photos to matter.
- **To see how much there is**, on the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan tinker --execute 'echo App\Models\File::withTrashed()->count()." files, ".App\Models\FileVersion::count()." versions, ".round(App\Models\File::withTrashed()->whereNotNull("storage_path")->sum("size_bytes") / 1e6)." MB in the Space";'
```

- **What a kept file costs.** Keeping a file embeds it once, in pieces, and an edit re-embeds only the pieces that changed. A 10 MB kept text file is a few cents; a CSV is only indexed for its first 2,000 rows. It shows in the spend line under the input like any other cost.
- **What a file costs per message.** A small attached file goes to the model whole (up to about 6,000 tokens); a larger one goes as an outline and she reads the parts she needs. An image or a scanned PDF is sent as pictures, which costs more than text, and again each time she looks at it again. If files make replies expensive, the limits are in `config/donna.php` under `files`.
- **If she doesn't find a kept file she should**, or drags in unrelated ones: `context.chunk_max_distance` and `context.related_chunks` in `config/donna.php`.
- Indexing runs on the `default` queue, which the worker already works ([queue-and-scheduler.md](queue-and-scheduler.md)). If it fails, the strip above the input says something failed behind the scenes, and `php8.4 artisan queue:failed` names `IndexFile`.

## GitHub and what it keeps

- **What is stored.** A copy of each repo's issues, pull requests, comments, milestones, checks and docs, in the database. All of it is text and small: thirty repos are a few megabytes. Something deleted on GitHub is marked as gone and leaves her lists and search; the row stays.
- **Webhook deliveries** are kept for 30 days as a log, then cleared by the daily clean-up. They are how you look at an event that failed:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan tinker --execute 'echo App\Models\WebhookDelivery::whereNotNull("error")->latest("id")->get(["event", "error", "created_at"])->take(5)->toJson(JSON_PRETTY_PRINT);'
```

- **Is it working?** `php8.4 artisan donna:github --status`, or ask her "is GitHub syncing?". A sync that gives up three times marks the integration failing and names the repo, she is told, and it clears when that repo next syncs cleanly, which the hourly catch-up tries.
- **Read everything again**: `php8.4 artisan donna:github --sync`. It is safe to run at any time; it changes nothing on GitHub.
- **Requests.** GitHub allows the App at least 5,000 requests an hour per account. A full read of about thirty repos is expected to take one or two thousand, and the hourly catch-up a few per repo *(unverified: counted from the code, not measured against your repos)*. If the allowance does run low she stops and carries on after it resets.
- **What it costs.** Syncing calls no model. Embedding the synced text is cents ([github-app.md](github-app.md)). Her GitHub tools are only sent to the model when it asks for them, so a message about anything else costs what it did before.
- **If she drags in unrelated issues or docs**, or misses ones she should find: `context.chunk_max_distance` and `context.related_sources` in `config/donna.php`.
- **Rotating the App's secrets, adding an account, disconnecting**: [github-app.md](github-app.md).

## What she did: the action log

Everything Donna changes is written to the `actions` table: what she remembered, corrected or forgot, who and what she saved, every file she created or edited, and everything she posted or asked to post on GitHub. There is no screen for it. Ask her ("what did you do today?", "what's waiting on me?") and she answers from it, or read it yourself on the server with `php8.4 artisan db`.

**It is never pruned.** Nothing deletes from `actions` or `trust_grants`, and nothing should: it is the record of what she did on her own. It holds summaries and ids, not copies of files or facts, so it stays small. A forgotten fact is logged by its number only, never its words. No credential or token is ever written to it.

What she did today (the server's clock is UTC; adjust the interval to taste):

```sql
select id, proposed_at, type, status, summary, autonomous, trust_grant_id is not null as under_trust, error
from actions
where proposed_at > now() - interval '24 hours'
order by id;
```

`status` is `executed` (done), `pending` (waiting for your tap), `declined`, `superseded` (you had her change the draft), `failed` (with `error` saying why) or `executing` (being sent right now). A failed row whose `result->>'outcome'` is `unknown` was sent and may have gone through: check GitHub. One that is `abandoned` belonged to a reply that failed before you saw it. `autonomous` is true when it ran without a tap: everything inside Donna, and anything on GitHub done under trust (`under_trust`).

What is waiting for you:

```sql
select id, proposed_at, summary, payload from actions where status = 'pending' order by id;
```

`payload` is exactly what will be posted if you approve. `/decline` in the chat declines all of them at once.

Only what reached GitHub, with where it went and whether you tapped:

```sql
select proposed_at, summary, status, result->>'url' as url, case when autonomous then 'under trust' else 'you approved' end as how, result->>'outcome' as outcome, error
from actions
where tier = 'external' and status in ('executed', 'failed')
order by id desc
limit 50;
```

Where she is trusted, and where trust was taken back:

```sql
select g.action_type, r.owner || '/' || r.name as repo, g.state, g.offered_at, g.granted_at, g.revoked_at
from trust_grants g join repositories r on r.id = g.repository_id
order by g.id;
```

Anything she changed in a reply that had read text from GitHub or a web page, which is where to look if she ever does something you didn't ask for:

```sql
select id, proposed_at, type, summary, autonomous from actions where read_outside_text and autonomous order by id desc limit 50;
```

The same things are in the server's log, `storage/logs/laravel.log`: one line each time an action changes state ("Action #12 executed: Comment on donna #1"), with its summary and never its payload, and a warning when one ends without a clear result.

**Approving is yours alone.** Only a tap in the app you are signed in to approves or declines. An API token (`donna:token`) is refused on those three addresses, so no script can approve for you.

**An action stuck on `executing`.** If the server restarts while she is posting, the row stays `executing`. The hourly catch-up closes any that is more than ten minutes old as `failed`, "Unknown whether it was posted: check GitHub". She never sends it again; if GitHub doesn't have it, ask her again.

**Taking trust back by hand.** Telling her is the way ("ask me before commenting anywhere in ptrnformat"). If you ever need to do it without her: `update trust_grants set state = 'revoked', revoked_at = now() where state = 'granted';`.

## Resizing the server

If the droplet regularly sits above about 80% memory, or swap is in steady use, resize it. **Change CPU and RAM only.** That kind of resize is reversible. Never grow the disk: a disk resize can't be undone.

## Spend

- The limit on the Anthropic key is the hard stop ([anthropic-api-key.md](anthropic-api-key.md)).
- She accepts at most 60 messages a minute, so a stolen sign-in can't run up the bill faster than that before the key's limit stops it.
- "What did you cost me this month?" is the running total. Voyage's first 200 million tokens are free and Donna prices them at list anyway, so her number runs slightly high.
- A model she uses that isn't in the pricing table in `config/donna.php` is recorded at $0 and reported as an error, so her totals would run low. Add its price when you change a model.

## When replies start failing

Replies opt into Anthropic's server-side refusal fallback, which is a beta. If Anthropic changes it and replies start failing with a request error, set `DONNA_REFUSAL_FALLBACK=false` in the site's environment and redeploy.

Otherwise start with the end of `storage/logs/laravel.log` on the server and `php8.4 artisan queue:failed` ([verify-setup.md](verify-setup.md)).

To see what a reply actually sent Anthropic and got back, read its traces (below).

In the web app a failed reply shows as "Donna couldn't reply" with **Try again**, which asks for the same reply again without re-sending your message.

## When notifications stop

See the table in [web-push.md](web-push.md#if-it-doesnt-work). The usual causes are the queue worker being down, a Donna tab left open and visible on another device, or the `VAPID_` keys having changed.

## Tuning

Every retrieval count and threshold (how many memories she looks at, when a topic counts as stale, token budgets) is in `config/donna.php`. Model choices are there too, each overridable from the environment ([environment-variables.md](environment-variables.md)).

### Reading traces

Every model call (replies, topic tagging, daily extraction, embeddings) writes a row to `traces`: the exact request body sent, the response, a `tool_calls` summary, any error, and a link to its row in `costs`. Nothing in the app shows them; read them with SQL on the server (`php8.4 artisan db`). Traces older than 90 days are deleted every night (`traces.keep_days` in `config/donna.php`).

The traces behind one reply, in order. `trigger_id` is the id of your message, not of Donna's reply:

```sql
select id, purpose, model, step, duration_ms, error, tool_calls
from traces
where trigger_type = 'message' and trigger_id = 123
order by id;
```

Tool calls that failed, newest first, with Anthropic's error code (`max_uses_exceeded`, `url_not_accessible`, …):

```sql
select t.created_at, t.trigger_id, call->>'name' as tool, call->'input' as input, call->>'error' as error
from traces t, jsonb_array_elements(t.tool_calls) as call
where call ? 'error'
order by t.id desc
limit 20;
```

What she was shown for a reply: the system prompt is `request->'system'`, and the memory block and your message are the last entry of `request->'messages'`. A failed call has `error` set and no `cost_id`; `request` is empty only if the connection never got through.

Why each source in "What I looked at" was picked is on the reply itself, in `messages.meta->'sources'`: each has `why.score` (retrieval score, higher is closer) and `why.matched`. `meaning` means it matched by embedding, `words` by full-text search, `project` or `linked` means a link to what the message was about boosted it, `named` means you named it, `fact` means a retrieved fact is about that person, and `near` means a topic close in meaning.

---

[← All setup instructions](README.md)
