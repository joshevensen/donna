# Phase 6.2 — Evals

A way to test any change to Donna against Josh's real life, on a schedule and on demand, and to review what she did in a mode of the same chat. It is the base for choosing models in [Phase 6.3](../phases.md): without scores per task kind there is nothing to choose from. Scope is in [`phases.md`](../phases.md); concepts in [`domain.md`](../domain.md); the pipeline it replays is [`phase-1.md`](phase-1.md), and the chat it lives in is [`phase-2.md`](phase-2.md).

**Status:** approved 2026-12-07 (user stories and design); being built. The open questions below are built with their defaults.

**Why now.** The vision calls the personal eval set a durable asset and says to rerun it when a model arrives. Phase 1 started it with `eval_examples` (a reply Josh flagged) and put the runner off until a model or prompt changed. Josh now wants Donna on the best model for the money (6.3), which needs a measured answer to "is Haiku good enough for tagging?" instead of a guess. Josh doesn't flag replies unprompted, so the set has to come from Donna noticing candidates and Josh reviewing them.

---

## User Stories

**Eval mode**

1. I type `/eval` in the chat and I'm in eval mode. Every message from then on has a border. Nothing said in eval mode becomes memory, Facts or extraction input. I leave by typing `/eval` again or saying I'm done.
2. When I enter, Donna says how many candidates are waiting and what kinds.

**Building the set**

3. Donna queues candidates on her own from signals found in code: I corrected or rephrased right after a reply; I retried; a reply split oddly into bubbles; an extracted Fact I later contradicted.
4. For a reply candidate she shows the exchange and asks whether it was good or bad and why. My answer, or "skip", is recorded.
5. For tagging she asks "was this the right topic?". For extraction she asks "was this Fact worth keeping?". Yes, no and a reason go into the set.
6. I can add cases by talking, such as "she should never say she missed me". Personality and boundary cases are written this way.
7. I can retire a case that no longer applies, such as after her character profile changes.

**Running it**

8. Every week the set replays against the models Donna currently uses, for replies, tagging and extraction. The result arrives as a bordered message in the chat, with a table: each task kind's score, cost and change since last week, and the cases that moved.
9. If a score drops past a threshold, I also get a push notification.
10. In eval mode Donna shows blind side-by-side pairs, last run's output against this one, for about 5 to 10 cases. I choose the better one or call it a tie. My picks check the judge model's scoring.
11. I can ask for an on-demand comparison, such as "Haiku 5.5 vs Sonnet 5.5 on tagging". She gives an estimated cost first and runs it only after I tap approve. The result is the same table.
12. I can ask how scores have moved over the last few months.

### Not in this phase

- **Code runs.** Replaying one is a full unattended build (Josh, 2026-12-07). They get their own eval when there is a reason to.
- **A monthly spend cap.** Added after a few weekly runs show what one costs (Josh, 2026-12-07). The table already shows each run's cost.
- **Acting on the results.** Choosing or switching a model is 6.3; this phase measures.
- **Catching a model change on its own.** The weekly run replays the models Donna is configured for. It notices drift (a model updated behind its name, or her profile or memory making replies worse). Comparing a model she isn't using is the on-demand run.

---

## Design

### What's decided and why

- **Replay the request that was sent, not a rebuilt one.** `traces` already keeps the exact request body of every model call for 90 days (system prompt, memory block, recent turns, tools). A case copies the request out of its trace when the case is created, so it survives the pruning, and a replay sends that body to another model. Rebuilding the context instead would not reproduce what Donna saw, because her memory has moved on. This is the blocker Phase 1 noted ("flagged examples don't keep the memory block yet"), and it needs no new recording: the trace is the memory block.
- **A replay never runs a tool.** A tool call in the response is recorded and compared; nothing is executed, so a replay can't remember, forget, comment or edit anything. This is enforced the way discussion mode is: the replayer has no tool runner at all, not a rule against using one.
- **Replay the steps that matter, not the whole run.** A reply is several steps (tool calls, then the answer). A case stores its first step's request (what she chose to do) and its last (what she said, given the tool results as they were). The first is scored by code against the original's tool calls; the last is scored by the judge.
- **Code scores whatever code can check; a judge model only scores what needs judgment.** Tagging is code: the topics the tagger returns against the topics Josh accepted. A reply's voice and pushback is judgment, so a judge model scores it against Josh's verdict and note. Extraction needs a judge only to decide whether a Fact Donna produced says the same as one Josh labeled; everything else is code.
- **The judge is a different model from the one it scores, and Josh checks it.** A model grading its own family favors it. The judge is fixed in config (default: the strongest model, since this is the one place quality matters more than price), and every run reports how often the judge agreed with Josh's blind picks. A judge that agrees less than a set share is shown as untrusted in the table, never hidden.
- **Eval is a mode of the one conversation.** Like discussion mode (`users.discussion_mode`, `messages.meta.discussion`, `DiscussionMode`), eval mode is a server-kept flag with a mark on each message and a restricted toolset. No second conversation and no threads, which keeps the vision's "one conversation, forever".
- **Eval messages are not memory.** They are excluded everywhere Donna reads the conversation: related exchanges, recent turns for ordinary replies, embedding, tagging, daily extraction and Facts written from them. A message flagged `eval` is never embedded, so retrieval can't find it. A test protects this.
- **Everything is stored as plain rows,** inspectable by query like `costs` and `traces`, and costs are recorded as their own purpose so "what did you cost me" can show evals separately.
- **One new worker outside the repo, nothing else.** The judge and the replays use the Anthropic key Donna already has, the weekly run uses the Laravel scheduler already on the droplet, and the thresholds are config values, not environment variables. The `evals` queue needs a second Forge queue worker (found in the build: the existing worker only runs `replies,default`); [`queue-and-scheduler.md`](../instructions/queue-and-scheduler.md) has it.

### Data model

`eval_examples` is replaced by the new tables, and its rows are migrated into `eval_cases`. `FlagReply` keeps working and now creates an active reply case.

| Table | Holds | Written by |
|---|---|---|
| `eval_cases` | One thing to test. `kind` (`reply`, `tagging`, `extraction`), `status` (`candidate`, `active`, `retired`), `signal` (`correction`, `rephrase`, `retry`, `odd_split`, `contradicted_fact`, `sampled`, `manual`, `flagged`), `verdict` (`good`, `bad`, or the accepted answer for tagging and extraction), `note`, `source` (the message, topic or Fact it came from), `original_model`, `original_output`, and the frozen `requests` (first and last step for a reply; the one request for tagging and extraction). Nullable `replayable` when the trace had already been pruned. | The candidate finder (candidates), `EvalReview` (verdicts), the eval tools (manual cases and retiring) |
| `eval_runs` | One run: `kind` (`weekly`, `on_demand`), the model used per task kind, the judge, `status`, `estimated_usd`, `usd`, `summary`, who approved it. | `RunEvals` |
| `eval_results` | One case in one run: the model's output, its tool calls, the code checks, the judge's score and reason, and the `cost_id`. | The replayers |
| `eval_pairs` | A blind pair for Josh: two results of one case, which side is which (randomized), and his `choice` (`a`, `b`, `tie`) once made. | `PairPicker`, `EvalReview` |

The table in a run's report is built from `eval_results` by code; nothing in it is a model's wording. `domain.md` gets the new entities (Eval Case, Eval Run, Eval Result, Eval Pair) in the same PR and its Eval Example entry is replaced.

### Finding candidates

A daily job (`FindEvalCandidates`, in `app/Evals`) looks at what happened since it last ran and queues cases. All of it is code over data Donna already keeps:

| Signal | How it's found |
|---|---|
| `rephrase` | Josh's next message after a reply is close to his previous one: embedding similarity above a threshold, within ten minutes |
| `correction` | Josh's next message led her to call `CorrectFact` or `ForgetFact` on something the reply said, found in the action log |
| ~~`retry`~~ | Dropped in the build: a retry only re-runs a failed reply in place and records nothing, so there is no data for it |
| `odd_split` | A reply split into more bubbles than a limit, or with a bubble under a few words |
| `contradicted_fact` | An extracted Fact (`provenance` extraction) that was superseded or forgotten, so extraction may have been wrong |
| `sampled` | A small random sample of tagging and extraction outputs, with new topics weighted up, because a candidate you never see can't show a miss |

Candidates are capped each week and ranked by signal; the rest are dropped, not carried forever. Each takes its frozen request from the trace at creation, so a candidate found late still has what it needs, and one whose trace is gone is made without a replay and marked as such.

### Eval mode

- **Entering and leaving.** `/eval` is a command like `/cost`: handled in the app, and it toggles `users.eval_mode` through `PUT /api/v1/me/eval`, so every device agrees. Saying "I'm done" to Donna in eval mode turns it off through a tool that is only offered there. Entering posts one bordered message from Donna stating the queue.
- **The border.** `MessageResource` exposes `eval` as it does `discussion`. A message written in eval mode, Josh's or Donna's, carries `meta.eval`, and the weekly report message carries it too. The web app draws a border on every message with it; `docs/design.md` gets the token.
- **Her toolset there.** Like `DiscussionMode`, enforced by what she can call: in eval mode she gets only the eval tools and read-only ones, none that change a file or reach outside. Each is classified:
  - `eval_next` and `eval_pair_next` — read the next candidate or blind pair (no change)
  - `eval_record` — the verdict, the note, and a pair's choice (`eval.review`, internal)
  - `eval_add` and `eval_retire` — a manual case, or retiring one (`eval.case`, internal)
  - `eval_report` — the last run's table, or a history over a period (read)
  - `eval_run` — an on-demand run: estimate, then propose (`eval.run`, below)
  - `eval_leave` — turn eval mode off
- **Nothing is written to memory from there.** Her memory tools aren't offered in eval mode, extraction and tagging skip eval messages, and the context builder leaves them out, so what Josh and Donna say about a bad reply doesn't become a Fact.
- **Who asks the questions.** The review itself is Donna's voice, so her replies in eval mode are model calls (writing in her voice, the same as any reply). What she asks and what gets recorded is code: the queue, the order, the pair randomization and the saved choice are all `app/Evals`, and the model only phrases it.

### Replaying

`app/Evals` holds the pieces; no existing class changes behavior for them.

- **`Replayer`** sends a case's frozen request body to a chosen model through the Anthropic client Donna already has, with the model swapped, and returns the output and its usage. For a reply it also returns the tool calls and executes none. It records a Cost row (new purpose `eval`, trigger the run) and writes no Trace, so replays don't bloat `traces`.
- **`Scorer`** per kind: `TaggingScorer` compares the tagger's topic set to the accepted one (code); `ReplyScorer` compares step-one tool calls (code) and asks the judge for the reply (a model, one structured answer with a score and a reason); `ExtractionScorer` asks the judge, in one call per case, which of Josh's accepted and rejected Facts the new output matches (a model; the counting after that is code).
- **`RunEvals`** is a queued job on its own `evals` queue, so a run never holds up replies. It replays every active case, writes `eval_results`, then builds the report. A failed call marks that result as failed and the run continues; the table counts failures instead of hiding them.
- **Extraction replays cost more.** A day's extraction request is large. Replays go straight through the API in this phase, so a run's real cost includes them at full price; if the first runs show they dominate, the Batch API (as the real extraction uses) is the way to halve it. The estimate and the table both show cost per kind.

### The weekly run and the report

- `RunEvals` is scheduled weekly in `routes/console.php`, on a day and hour in `config/donna.php`, against the models in `config/donna.php`.
- The report is a bordered message from Donna, posted into the chat by code, with a table per task kind:

| Kind | Score | vs last run | Cost | Cases | Failures |
|---|---|---|---|---|---|

  followed by the cases whose score moved most, each with a link to open it. It also gives the judge's agreement with Josh's picks and how many pairs are waiting. Phrasing is a template: no model call.
- **A drop** past `evals.drop_threshold` on any kind (default 10%, tuned after the first runs) sends a push notification as well. No other result does.
- **Pairs.** After a run, `PairPicker` queues up to a set number of blind pairs (default 8) between this run's output and last run's: the cases the judge's score moved most, plus a few chosen at random, so the sample shows both what changed and what didn't. They wait in eval mode. Unrated pairs never block or delay the report; they only lower the report's "judge checked" figure.
- **History.** `eval_report` answers "how have scores moved" from `eval_runs` and `eval_results` by query: a table per run over the period.

### On-demand comparisons

"Compare Haiku 5.5 with Sonnet 5.5 on tagging" in eval mode calls `eval_run`, which asks `App\Actions\Actions` to propose a new action, `eval.run`. Its card shows the models, the kinds and cases, and a cost estimate worked out by code from each case's frozen token counts and the pricing table in `config/donna.php`. It waits for Josh's tap, every time, and is never offered for trust. It runs inside Donna but spends real money, so it must always wait for a tap. No existing tier fits: `Permanent` runs at once on Josh's word, and `External` can be trusted away. The build adds a small tier (or a flag on `ActionType`) for "always a tap, never offered for trust"; naming it is part of the build. After the tap, the run is the same `RunEvals` job and ends in the same table.

---

## Data this phase writes

Per CLAUDE.md the data model says what writes every table, so nothing is defined that nothing fills:

| Table | Written by |
|---|---|
| `eval_cases` | `FindEvalCandidates`, `FlagReply`, `eval_add`, `eval_record`, `eval_retire` |
| `eval_runs` | `RunEvals` (weekly schedule; `eval_run` after a tap) |
| `eval_results` | `Replayer` and the scorers, inside `RunEvals` |
| `eval_pairs` | `PairPicker` after a run; `eval_record` for the choice |
| `costs` | the replays and the judge (purpose `eval`, trigger the run), and her replies in eval mode (purpose `reply`) |
| `users.eval_mode`, `messages.meta.eval` | `PUT /me/eval`, the message controller |

---

## Tests

Each protects a story or an invariant. Feature tests through the endpoint, command or job, with every model and the Anthropic client faked, and no real network.

- **Eval mode isn't memory** (story 1). A message sent in eval mode is not embedded, not retrieved, not in anyone's recent turns, not tagged, and not in the extraction window. One test over each place, as a dataset.
- **The toolset is enforced** (story 1). In eval mode she isn't given a memory, file or external tool.
- **Candidate signals** (story 3). One dataset: each signal's data produces a candidate, ordinary data produces none, and the weekly cap holds.
- **A replay executes no tool** (the invariant above). A faked response asking for `remember` records the call and changes nothing.
- **Tagging is scored by code** (story 5, 8): a dataset of tagger outputs against accepted topics.
- **The report** (story 8, 9): a weekly run posts one bordered message with the table, a drop past the threshold sends a push, and a smaller one doesn't.
- **On-demand waits for the tap** (story 11): the run doesn't start until the action is approved, and the estimate on the card matches the frozen counts.
- **Judge agreement** (story 10): picks against the judge's scores give the figure in the report; below the floor the table says the judge is untrusted.
- **Migration** (the data model): an existing `eval_examples` row becomes an active case.
- **Web** (Vitest): `/eval` toggles the mode and bordered messages render with the border. No Playwright flow is added.

A reply's *quality* is the eval's job, so no test asserts on the judge's or Donna's wording.

---

## Docs this changes

- **`domain.md`**: Eval Example becomes Eval Case, Eval Run, Eval Result and Eval Pair, and the relationships diagram changes with them.
- **`design.md`**: the border token for eval messages.
- **`phases.md`**: Phase 6.2 gets its link and a status line.
- **`CLAUDE.md`**: `app/Evals` in the layout, and the eval-mode rule beside the discussion-mode one.
- **`docs/instructions/`**: `queue-and-scheduler.md`, for the `evals` worker and the two new scheduled jobs.

## Model calls

One-line reason each, as CLAUDE.md asks:

- **Her replies in eval mode:** writing in Donna's voice, the same reason as any reply.
- **The judge on a reply:** whether a reply matches Josh's verdict and note is judgment.
- **The judge on an extraction:** whether two Facts say the same thing is judgment; the counting after it is code.
- **The replays themselves:** the thing under test.

No other model call is added. Tagging scores, candidate finding, pair picking, report building and cost estimates are code.

---

## Open questions

Defaults are what the build uses if Josh doesn't say otherwise.

1. **What counts as an odd split.** Default: more than five bubbles, or any under three words. Tuned from what the first candidates show.
2. **The push threshold.** Default: a drop of more than 10% on a task kind between weekly runs.
3. **When pairs go unrated.** Default: they wait in eval mode, up to two weeks' worth, and then the oldest are dropped. The report posts regardless, with the judge shown as less checked.
4. **The judge model.** Default: the strongest model in the pricing table. A weekly run's cost is dominated by the replays, not the judge, but this is the figure to look at after the first run.
5. **Whether a replay survives a model switch.** An earlier step's content in a stored request can carry things tied to the model that wrote it (thinking blocks, for one). I haven't checked whether Anthropic accepts such a request on a different model. If it doesn't, replies are replayed from their first step only for a different model, and the last-step score is dropped for it. The first build tests this against the real API once, before anything depends on it.
6. **Extraction replays through the API or the Batch API.** Default: the API, for simplicity. Revisit once a run's cost is known.
