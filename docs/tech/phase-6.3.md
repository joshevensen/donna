# Phase 6.3 — Model catalog

Donna keeps a catalog of the chat models she can use, with what each costs and how it scores on the work she does, and proposes the cheapest model that is good enough for each job. Josh enters the prices, approves each new model's place, and taps every switch. It builds on [Phase 6.2](phase-6.2.md): the scores come from its eval runs, and a model can't be chosen on a score that doesn't exist. Scope is in [`phases.md`](../phases.md); concepts in [`domain.md`](../domain.md); the cost records it prices are [`phase-1.md`](phase-1.md); the approvals it uses are [`phase-5.md`](phase-5.md).

**Status:** built, in review. The user stories were approved by Josh on 2026-12-07. The build used the default for each of the [Open questions](#open-questions); what it found is noted under each.

**Why.** Her models are set by environment variables (`DONNA_REPLY_MODEL` and two more) and her prices by hand in `config/donna.php`, and nothing tells her when a model arrives, is deprecated, or would do a job for a tenth of the price. Josh wants her to pick models by measured capability and cost, not by habit.

**Vision check.** `vision.md` lists "model routing tables and cost-juggling logic" in the layer to keep thin and easy to delete, and `CLAUDE.md` repeats it. This phase stays on the right side of that: a catalog, a score per capability from the evals, a rule written in code, and a human tap on every change. There is no router in front of messages, no model that chooses a model, and nothing that switches on its own. Deleting the phase later means putting three model names back in config.

---

## User Stories

**The catalog**

1. A scheduled job asks Anthropic for its models and finds new ones. Donna tells me in chat: "New model: X."
2. For a new model, one model call proposes where Donna could use it (reply, tagging, extraction), with a reason for each. I approve or edit the capabilities in chat, and nothing goes live until I do.
3. I enter prices by telling Donna ("Haiku 5.5 is $0.10 in, $0.50 out"). Until a model has a price, Donna won't use or evaluate it. I can change a price the same way, and past costs keep what they were billed at.
4. If the job sees that a model Donna uses is deprecated or retired, she tells me in chat and by push, with the date. She never switches on her own.
5. `/models` lists each model with its status, its price, and for each capability its latest score and whether it's the one in use.

**Choosing models**

6. Each capability has a current model and a margin I set. The models Donna uses come from the catalog, not from environment variables.
7. After I approve a new model's capabilities and price, Donna offers an eval run on them. It's the on-demand run from 6.2, with the cost shown and a tap to approve.
8. When new scores arrive (weekly or on demand), Donna checks for each capability whether a cheaper model scores within my margin of the current one. If so she proposes the switch: "Tagging: Haiku 5.5 scores 0.93 against Sonnet 5.5's 0.95, within your 0.05 margin, and costs about 80% less. Switch?" I tap approve and it takes effect.
9. I can set a model or a margin myself at any time ("use Opus for replies", "tagging margin 0.03").
10. I can ask for the history of what changed and when, with the scores at the time.

**Settled in the design round (Josh, 2026-12-07)**

- A switch is proposed only from scores no older than four weeks. Older scores get an offer of a fresh run first.
- A switch changes only the model. Effort, token limits and cache lifetime stay with the capability, and Donna warns when a model might not accept one of them.
- Each capability also has a floor: a minimum score a model must clear, in addition to the margin.

### Not in this phase

- **Switching without his tap,** including when a model is retired. She tells him; he decides.
- **A router,** or Donna choosing a model per message. Models are chosen per capability.
- **Code runs and embeddings.** Code runs stay on the Max subscription and their own skills; embeddings stay in config (Josh, 2026-12-07: he'll rarely change Voyage models).
- **Reading prices from a web page.** Josh enters them.
- **New capabilities.** The list is the three jobs she has today. It grows when a real job needs a measurement.

---

## Design

### What's decided and why

- **The class is `AiModel`, the table `ai_models`.** `Model` would collide with Eloquent's.
- **Capabilities are an enum in code,** `App\Enums\Capability`: `Reply`, `Tagging`, `Extraction`. They match `CostPurpose` and the task kinds 6.2 scores, so a score, a cost and a setting all talk about the same thing. Each case carries a one-sentence description of the job, used by the proposal call.
- **The catalog holds facts and Josh's decisions; the evals hold the scores.** A score is copied onto the catalog only as "the latest, from run N, on this date", so `/models` doesn't have to query the eval tables, and a proposal can check its age.
- **The choice is code.** A model never picks a model. The rule is below, and it is a query over numbers Josh can read.
- **Every change to what Donna runs on needs Josh.** Setting a model himself is his word. A switch Donna suggests always waits for his tap, whatever trust he has earned elsewhere.
- **Prices move from config to the table.** `Pricing` reads `ai_models`, falling back to config only for what isn't in the catalog (the Voyage model). The batch discount and web search price stay in config; they aren't per model.
- **Nothing outside the repo changes except deleting three variables.** The sync uses the Anthropic key Donna already has and the scheduler already running on the droplet. Details under [Docs this changes](#docs-this-changes).

### Data model

| Table | Holds | Written by |
|---|---|---|
| `ai_models` | One row per model ID: `provider`, `model_id`, `display_name`, `status` (`proposed`, `active`, `deprecated`, `retired`), `retires_at` (nullable), the API's own capability flags, prices (`input`, `cache_write`, `cache_write_1h`, `cache_read`, `output`, `long_context` as a JSON block where one applies) with `priced_at` (null until Josh enters them), `first_seen_at`, `notified_at` for each kind of news | `SyncModels`, and the price tool |
| `ai_model_capabilities` | One row per model and capability: `fit` (`proposed`, `approved`, `rejected`), the proposal's one-line `reason`, and the latest result: `score`, `cost_per_case_usd`, `eval_run_id`, `scored_at` | The proposal job, the approval tool, and a listener on 6.2's finished runs |
| `capability_settings` | One row per capability: the current `ai_model_id`, `margin`, `floor` | The migration (seeded from today's config), the model and settings tools, an approved switch |

There is no history table. The history of what changed is the action log, `App\Actions\Actions` already records every change with its payload, so a switch is an action `model.set` whose payload holds the capability, the models before and after, and the scores and margin at the time. "What changed and when" is a read of the log, like `ActionLog` already does.

### The sync

`donna:models:sync` is an artisan command, scheduled daily in `routes/console.php`, that:

1. Lists models from Anthropic's Models API, active and deprecated, and upserts `ai_models` by model ID.
2. Marks a new ID `proposed` and queues `ProposeCapabilities` for it.
3. Notes a status change on a model Donna uses (to deprecated or retired) so that Josh is told.

What the API gives and doesn't, as far as I could confirm: IDs, a display name and capability flags, and a lifecycle filter of active, deprecated and retired. It has no prices. Whether it returns a retirement date is not verified; see [Open questions](#open-questions).

A model ID that Anthropic reports with a date suffix matches its undated row, as `Pricing` does today.

### A new model

1. **News.** The sync writes a note for Josh's next reply (the way a stalled run does): "A new model appeared: Claude X. It has no price yet." No push; a new model isn't urgent.
2. **The proposal.** `ProposeCapabilities` is one model call with structured output: for each capability, whether the new model is worth trying (`yes` or `no`) and one sentence why. It is given the capability descriptions, the new model's name and API flags, and the models already in the catalog with their scores for comparison. It may use Anthropic's server-side web search, capped at a few uses, to read the model's announcement, because the proposing model can't know a model newer than itself. Whatever it reads from the web is untrusted text and only ever reaches Josh as a reason to read; nothing acts on it. The guess is weak by construction, and says so; the evals give the real answer.
3. **Approval.** The note tells Josh the proposal. He approves, edits or rejects each capability in chat, which sets `fit`. A rejected fit is never evaluated or proposed again.
4. **Price.** He tells Donna the price; she saves it with the price tool, and asks for any field he left out (cache rates are optional and default from the input rate by the same multipliers `config/donna.php` documents).
5. **The offer.** Once a model has an approved fit and a price, `Pricing` can bill it and 6.2's on-demand run can use it. Donna offers the run: the models, the capabilities, the estimated cost, and Josh's tap, exactly as in 6.2.

A model with no price is never assigned and never evaluated. Without this, its calls would be recorded at $0, which is the failure `CostRecorder` reports today.

### Choosing

After every finished eval run (weekly or on demand), `ProposeSwitches` runs once per capability, in code:

1. The current model's score for the capability must be from the last four weeks. If it isn't, there is nothing to compare against: Donna offers a fresh run instead and stops.
2. A candidate is a model whose `fit` for the capability is approved, priced, and active (not deprecated or retired), whose score for it is also from the last four weeks, and that clears the **floor** and is **no more than the margin below** the current model's score.
3. Among candidates cheaper than the current model per case, cost measured from the eval run's real cost (`cost_per_case_usd`) and not from list prices, pick the cheapest; ties go to the higher score.
4. If one is found, `ProposeSwitches` calls `Actions::propose` for `model.set` with a card that shows both scores, the margin, the cost difference and the run it's from. It asks every time and is never offered for trust. The same card is not proposed again after a decline unless a newer run changes the scores.
5. If the **current model scores below the floor**, she says so and proposes the cheapest model that does clear it, even if costlier. This goes a little beyond the stories (a floor with nothing to do when the current model fails would be pointless), so it's listed under [Open questions](#open-questions).

A tap applies the change to `capability_settings`, so the next reply, tag or extraction uses the new model. Nothing in flight is interrupted: `GenerateReply` and the batch builder read the setting when they start.

A switch changes only the model. The capability's other settings (effort, `max_tokens`, cache TTL, timeouts and `refusal_fallback`) stay in `config/donna.php`. When Josh sets, or approves, a model for a capability, code checks the model's API capability flags against the settings in use and the card warns about any it can't confirm (`effort`, for one; which models accept it was not verified, and the build checks).

### Setting things by hand

Josh can say "use Opus for replies", "tagging margin 0.03" or "replies need at least 0.9". A deferred tool bundle, `ModelBundle`, in the style of `GitHubBundle` and `CodeTaskBundle`, holds the tools, so their definitions aren't sent with messages that don't need them:

- `models` (read): the catalog, as `/models` shows it
- `model_price` — saves a model's price (`model.price`, internal, on his word)
- `model_fit` — approves or rejects a capability for a model (`model.fit`, internal, on his word)
- `model_set` — sets a capability's model by his word (`model.set`, "on Josh's word")
- `capability_set` — margin and floor (`capability.set`, internal)
- `model_history` (read): the changes, read from the action log

Every one is classified and goes through `Actions`. Unlike a suggested switch, `model_set` on his own word runs at once, as the other "on his word" actions do (and waits for a tap, as they do, if the reply that asked for it read text from outside).

### Deprecations

When the sync sees a model that a capability uses move to deprecated or retired, it writes a note for Josh's next reply and sends a push, once, with the retirement date when Anthropic gave one. It changes nothing: a retired model's calls will fail, which the existing error handling reports, and Josh decides what replaces it. Until he does, `ProposeSwitches` treats the current model as below the floor so a replacement is proposed with the next scores.

### `/models`

A command like `/cost`, handled in the web app. It reads `GET /api/v1/models` and shows each model as a row: its status (and retirement date), its price per million tokens, and per capability its latest score and when it was scored, and the capability it is currently the one in use for. Capabilities are ordered as in the enum, models cheapest first within a status. No model call and no cost; `resources/js/lib/commands.ts` and its test gain one entry.

### Reading the setting

`App\Catalog\Models` (a thin class; the folder is new, like 6.2's `app/Evals`, and noted in the PR) resolves `Capability::Reply->model()` to the current row and is read by `Donna`, `TopicTagger`, `ExtractionRequests` and `StartExtraction` in place of `config('donna.models.*.model')`. The setting is cached for the length of one request or job and cleared when it changes. The migration seeds the three settings from the current config values, so a deploy changes nothing until Josh does.

---

## Data this phase writes

| Table | Written by |
|---|---|
| `ai_models` | `SyncModels` (daily), the price tool, the migration (copies today's `pricing.models`) |
| `ai_model_capabilities` | `ProposeCapabilities`, `model_fit`, the listener on a finished 6.2 run |
| `capability_settings` | the migration, `model_set`, `capability_set`, an approved switch |
| `actions` | every tool above and every proposed switch, through `Actions` |
| `costs` | the proposal call (purpose `catalog`, a new `CostPurpose`) |

---

## Tests

Each protects a story or an invariant. Feature tests through the command, job or endpoint, with every model and the Anthropic client faked, and no real network.

- **The sync** (story 1, 4): a new model ID in the faked API creates a `proposed` row and queues the proposal; a known model changing to deprecated writes a deprecation note and a push once. One dataset over status changes.
- **No price, no use** (story 3): a model without a price can't be set for a capability, and is left out of an eval run.
- **Approval gates it** (story 2): a proposed fit changes nothing until approved; a rejected fit is never proposed or evaluated.
- **The switch rule** (story 8): a dataset over the cases: within margin and cheaper is proposed; within margin but dearer isn't; below the floor isn't; a score older than four weeks isn't; a deprecated model isn't; the current model below the floor proposes the cheapest that clears it.
- **A suggested switch always waits** (story 8): the setting is unchanged until the tap, and a repeat of the same decline isn't proposed again.
- **His own word runs at once** (story 9): `model_set` applies, `capability_set` applies, both appear in `model_history`.
- **The seed** (story 6): after the migration the settings equal today's config models, and the prices equal the old config table.
- **Pricing** (story 3): `Pricing` prices a call from the table, and a model missing from it is still recorded at $0 and reported, as now.
- **`/models`** (story 5): the endpoint's shape, and the web command (Vitest).

No test asserts on the proposal's wording; whether it was a good guess is what the evals are for.

---

## Docs this changes

- **`domain.md`**: Model, Model Capability and Capability Setting, and the sentence in the cost section about prices.
- **`phases.md`**: Phase 6.3 gets its link and a status line.
- **`vision.md`**: model routing (the cost section) says models are chosen per capability from measured scores with Josh's tap, and the "absorb" list keeps the catalog small.
- **`CLAUDE.md`**: `app/Catalog` in the layout, and the stack row for the LLM provider.
- **`docs/instructions/environment-variables.md`**: the `DONNA_REPLY_MODEL`, `DONNA_TAGGING_MODEL` and `DONNA_EXTRACTION_MODEL` rows come out, with a "Before deploying" note that they no longer do anything and can be removed from the server's `.env`. `DONNA_EMBEDDING_MODEL` stays. A test fails if an `env()` in `config/donna.php` has no row, so the config and the table change together.
- **No new instruction file.** There is no new account, key, cron or daemon: the scheduler and the Anthropic key already exist.

## Model calls

- **Proposing where a new model fits:** judging a model's strengths from its description is judgment, and the call runs once per new model.
- **Her replies when she talks about any of this:** writing in Donna's voice, as for any reply.

No other model call is added. The sync, the switch rule, the cost comparison, the price checks and `/models` are code.

---

## Open questions

Defaults are what the build uses if Josh doesn't say otherwise.

1. **Retirement dates.** I haven't confirmed that Anthropic's Models API returns a date for a deprecated model, only the status. Default: the notice gives the date when the API provides it and says "date not given" when it doesn't, and Josh can tell her the date to keep on the row. The build checks the real response before relying on either. *Found in the build:* the SDK's `ModelInfo` type (anthropic-ai/sdk v1.14.0) has `lifecycle` (active, deprecated, retired), `deprecated_at` and `retires_at`, both nullable; the sync stores `retires_at` and the notice says "Anthropic gave no retirement date" when it is null. Read from the SDK's types, not a live call (the build environment has no API key) *(unverified against a live response)*.
2. **Which models take `effort`.** Not verified. Default: the card warns for any model whose API capability flags don't confirm it, and the setting is left as it is. *Found in the build:* the same type has `capabilities.effort` with `supported` and one flag per level (`low`, `medium`, `high`, `xhigh`, `max`), plus `structured_outputs` and `batch`. The sync stores them, and the card warns when a capability's effort level, structured output (tagging, extraction) or the batch API (extraction) isn't confirmed. *(unverified against a live response)*
3. **A floor that fails.** Story 8 proposes only switches to a cheaper model. Default: when the current model scores below its floor, Donna proposes the cheapest that clears it, even if it costs more, and also when the current model is deprecated. It's the one rule beyond the stories. *Built as the default.*
4. **Scale.** Margins and floors are on 0 to 1. 6.2 reports scores as a share; its build should confirm they're on this scale. *Found in the build:* 6.2 stores each result's score on 0 to 1 (the judge's 3 of 5 is 0.5), and the catalog copies the mean per model and kind.
5. **A fresh run when scores are stale.** Default: Donna offers the 6.2 on-demand run on the current and candidate models, with its cost and a tap. She does not start it. *Built as the default.* A newer offer replaces one still waiting, and one Josh declined isn't offered again until the scores change.
6. **How a proposal is forced to ask.** `Actions::propose` takes a `mustAsk` flag, which appears to do what a suggested switch needs. If it does, 6.2's "new tier" for `eval.run` isn't needed either. The build checks. *Found in the build:* `mustAsk` makes `Actions::propose` wait for the tap whatever trust is granted, and `model.set` is a permanent-tier type, which is never offered for trust. No new tier was needed for it; 6.2's spending tier for `eval.run` was already built and stays.
