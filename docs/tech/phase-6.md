# Phase 6 — Tasks + Code Work

Josh and Donna write specs together. Claude Code builds them unattended, in dependency order, while Josh is doing something else, and leaves a pull request for him to review and merge. Specs, ordering and status live in Donna, not on GitHub. GitHub is only where the code and the pull requests are. Scope is in [`phases.md`](../phases.md); concepts in [`domain.md`](../domain.md); the GitHub sync this watches pull requests through is [`phase-4.md`](phase-4.md); the approvals it gates "ready" with are [`phase-5.md`](phase-5.md). The Orc side is [hexbyte#45](https://github.com/joshevensen/hexbyte/issues/45).

**Status:** draft, rewritten from scratch on 2026-12-03 from Josh's discussions with Donna (Dec 2–3) and with Claude Code (Dec 3). This replaces the earlier draft, which handed Orc specced GitHub issues and tracked them with labels. The user stories are proposed and still need Josh's pass. Nothing here is built. Josh answered the first round of open questions on 2026-12-03 (Donna reads all code; tests first; the backlog becomes Code Tasks in the chat; `Orc::idea()` goes), and the Vision, `phases.md`, `domain.md` and `CLAUDE.md` were updated to match; see [Docs this changes](#docs-this-changes). On 2026-12-03 Josh also settled the last two: Jobs and Workers move to Phase 7, and budgets are attempts.

---

## User Stories

*Proposed, for Josh to edit.*

### Writing a spec

- I tell Donna what I want built. She proposes a tier, interviews me, and writes the spec as we go: the goal in my words, the decisions with what was rejected, acceptance criteria I can test, and what's out of scope. I decide; she writes.
- When a task needs a mockup, either of us says so. I go to Claude Code, run `/orc:task-mockup 42`, and it builds a first mockup from the task's spec and the real code; we tune it together there. `/orc:task-update 42` sends the mockup to Donna. When I come back to her, she knows the mockup arrived and what changed while we tuned it, and we finish the spec and mark it ready together.
- Donna can read all of the code in my repositories, so her questions and the spec fit what's actually there. When she still can't answer something, she says so instead of guessing, and the question is settled before the spec locks.
- Every edit to a spec is kept, so I can see what changed and when.
- I only spec the next three to five tasks. The rest stay ideas.

### The queue

- I say "ready" and the task joins the queue. Only I can do that. Donna can't mark her own spec ready.
- A task can depend on others. It doesn't start until they're merged.
- Work that spans repositories is a parent task with a child task per repository, each with its own spec and PR.
- "What's next?" or "what are you working on?" shows the queue: what's building, what's waiting on me, what's blocked and why, and what's next.
- I can reorder the queue by telling her.

### Building

- Once a task is ready, it starts without me opening Claude Code. Claude Code opens a draft PR first, builds, gets CI green and marks the PR ready.
- If it gets stuck, it asks one specific question on the PR and stops. Donna sends me a push notification with the question. It never guesses.
- It never merges. Neither does Donna.

### Review

- The PR reads in two minutes: the outcome, each acceptance criterion with the test that proves it, mockup and result side by side, deviations from the spec, what to read closely, and what only I can check.
- When I comment on the PR, nothing happens until I tell Donna to go. Then the same PR is revised.
- When I merge, the task is done and whatever was waiting on it starts.

### The old backlog

- I ask Donna to go through a repository's open issues, and we turn each into a task in the chat, the way we'd write one from scratch. I close the issues on GitHub myself.

### Not in this phase

- Merging, ever.
- Boards, labels, comment threads, notifications beyond the push for a question, due dates, estimates. The queue needs none of them.
- Running several tasks at once.
- Donna making mockups herself. Mockups are made in Claude Code, where the code is.
- Jobs, Workers and durable workflows: moved to Phase 7 (see [What happened to Jobs and Workers](#what-happened-to-jobs-and-workers)).

---

## Design

### What's decided and why

- **Specs live in Donna, not in the repo or in issues.** Ordering and status never go through git, so no branch conflicts and no stream of commits to `main`. Claude Code can't reach GitHub Projects, which is what ruled GitHub out for ordering.
- **Keep it thin.** The test for every feature is: does the runner need it to order and run the queue? If not, it isn't built. If Josh catches himself designing a board view, stop.
- **Plain markdown.** A spec is a markdown File. Leaving Donna is an export.
- **Spec just in time.** Only the next three to five tasks get a full spec. A spec written weeks ahead goes stale against the code.
- **The PR carries a snapshot of the spec.** The repo records what was built and why, and it's the backup if Donna's database is lost.
- **Three new Orc skills, all reading from and writing to Donna's API:** `/orc:task-mockup` (Josh, interactive: make a task's mockup), `/orc:task-update` (Josh, interactive: send it back to Donna) and `/orc:task-build` (unattended: build a ready task). The existing Orc skills stay for Josh's own work outside Donna.
- **Done is a green PR.** Josh merges.
- **The concept is a Code Task.** `domain.md` already has Task: Josh's own to-dos, with Nudges, arriving in Phase 7. A unit of code work is a **Code Task** (`code_tasks`), so the two never share a table or an API. Josh still just says "task", and the PR title still reads `Task 42:`; Donna knows which he means from context.

### Tiers

Donna proposes the tier when a session starts; Josh overrides it.

| Tier | Use for | Spec | Orc's checks |
|---|---|---|---|
| `trivial` | a bug fix, dependency bump, copy tweak | a title and a sentence or two | Light |
| `normal` | an ordinary feature or change | goal, decisions, acceptance criteria, out of scope | Standard |
| `ui` | anything with meaningful screens | the full spec plus the approved mockup | Standard, with screenshots compared in the PR |
| `exploratory` | when Josh won't know what he wants until he sees it | none yet: a throwaway prototype first, made by hand | never queued until it becomes another tier |

**Risk** is a separate flag: `normal`, `money` or `auth`. `money` or `auth` sends any tier to Orc's Heavy checks, and the PR names the files to read closely. Checkout, auth and Square paths are `money` or `auth`.

### The spec

A markdown File, so it is versioned like any other File. Sections, in order:

1. **Goal** and **Why**, in Josh's words.
2. **Decisions**: Orc's table, `| # | Where | Decision | Options | Chose | Confidence | Why |`, so `App\Integrations\GitHub\Orc::decisions()` reads it unchanged.
3. **Acceptance criteria**, each with an ID (`AC-1`, `AC-2`…) and each testable.
4. **UI** (`ui` tier): screens; their empty, loading, error and full states; copy; the approved mockup.
5. **Out of scope**, stated explicitly. This is the main defense against a PR that grows.
6. **Needs human check**: what tests can't cover, such as Square in person.

**Size check:** if it won't produce a PR Josh can review in about ten minutes, split it into child tasks.

### Statuses

| Status | Meaning | Set by |
|---|---|---|
| `idea` | a line, no spec | Donna or Josh |
| `draft` | spec being written | Donna |
| `ready` | locked and queued | **Josh only** |
| `building` | a run has claimed it | the run, through the API |
| `blocked` | the run asked a question and stopped | the run, or Donna from the PR |
| `review` | the PR is ready and CI is green | Donna, from the webhook |
| `revise` | Josh said go on his review comments | **Josh only** |
| `done` | the PR merged | Donna, from the webhook |
| `dropped` | not doing it | Josh |

A parent task has no status of its own beyond `idea`/`draft`. It is done when every child is.

### The queue

- `next` is code, not a model call:
  1. Nothing is handed out while any task is `building` (one at a time to start).
  2. `revise` tasks come before `ready` ones.
  3. A `ready` task is eligible only when every task it depends on is `done`.
  4. Then by position, which Josh sets by telling Donna.
- Dependency cycles are refused when a dependency is added.
- A `blocked` task leaves the queue until Josh answers and says go. That sets it back to `ready`, or `revise` if it has a PR.

### How a run starts

Code work runs as a **Claude Code cloud scheduled task** (Anthropic's docs: code.claude.com/docs/en/routines). One scheduled task holds all of Josh's code repositories, a cloud environment and a saved prompt that runs `/orc:task-build`. Every run is a full Claude Code session on Anthropic's infrastructure, drawn from the Max subscription.

- **The API trigger is the main path.** When Josh marks a task ready or says go, and when a task finishes, Donna POSTs to the scheduled task's `/fire` endpoint with the task ID in `text`. The response holds the session's ID and URL, which she stores on the task.
- **An hourly schedule is the fallback**, so anything missed is picked up.
- **The run asks Donna for its task** (`GET /code-tasks/next`) and claims it. The ID in the fire payload is a hint only: `text` arrives marked as untrusted, and the work itself always comes from Donna's API. Two runs racing for the same task can't both build it, because only one claim succeeds.

*Facts here are from Anthropic's docs as of 2026-11-28. The feature is a research preview, so recheck before building:* 30 API fires an hour per task and 100 per account; the schedule is hourly at most; there is no API for a run's status or token use; and when usage runs out, runs are rejected until the window resets (or bill as overage if usage credits are on).

### How a run builds (`/orc:task-build`, hexbyte#45)

1. Claim the task.
2. Open a draft PR straight away, from an empty commit: title `Task 42: {title}`, body starting `<!-- orc:task 42 -->` with the spec snapshot collapsed. Report the PR to Donna. From here the PR is how the run talks to Josh.
3. Write tests from the acceptance criteria first, then build until they pass (every tier but `trivial`). Check at the tier's level, then get CI green within a fixed number of attempts.
4. Rewrite the PR body for review, keeping the marker and the snapshot, then mark the PR ready. Never merge.
5. When stuck: post a PR comment starting `<!-- orc:question -->` with one specific question, call Donna's blocked endpoint with the same question, and end the run.
6. A `revise` run reads the comments since its last push, fixes them on the same branch, replies to each and marks the PR ready again.

### Watching the PR

Phase 4's webhook already syncs pull requests, comments and checks. Donna links a PR to its task from the `orc:task` marker, accepted only from an account Orc posts from (`Orc::wrote()`). The `Task 42:` title is for Josh to read; the marker is what counts. The API report is a second path, so a failed call loses nothing.

| On GitHub | The task becomes |
|---|---|
| PR opened, draft | stays `building`; PR linked |
| `orc:question` comment from Orc | `blocked`, with the question; push to Josh |
| marked ready, CI green | `review`; Donna reports in her voice, with the link |
| Josh comments or requests changes | stays `review`; Donna notes it and waits for his go |
| merged | `done`; dependents become eligible; Donna fires the next run |
| closed without merging | `blocked` with reason "PR closed", for Josh to decide |

**Stalls:** a task `building` with no push or PR activity for two hours (a config value) is reported as stalled, with its session link. Donna doesn't retry it on her own.

### Writing specs with Donna

- Spec sessions run in the web chat. Donna proposes the tier, interviews, and edits the spec File as answers come in. Tools: `code_task.create`, `code_task.update` (title, tier, risk, parent, dependencies, position), and `file.edit` for the spec body. All of them are internal Actions.
- **Ready and go are Josh's word.** `code_task.ready` and `code_task.go` are Action Types in the "permanent, on his word" tier: they run when Josh says so in the reply, and wait for a tap when the reply read outside text. They are never offered for trust. The model can't mark a task ready on its own initiative, and no rule about it is left to the prompt.
- **Mockups** are made in Claude Code, not in the chat ([Mockups](#mockups)). Donna's part is noticing a task needs one, saying so, and folding what comes back into the spec.
- **Code facts:** Donna reads the source herself ([Reading the code](#reading-the-code)). When a spec needs a fact she still can't settle, it goes into the spec as an open question, and the spec can't lock until it's answered.

### Reading the code

Donna needs to see all of the code in every synced repository, not only its docs, to write specs that fit it. Decided 2026-12-03.

- **No new GitHub permission.** The App already has Contents read-only on every repository (Phase 4 used it only for markdown). Nothing is written.
- **A working copy per repository on Donna's server**, shallow, on the default branch only, refreshed when GitHub sends a `push` to it and at the hourly catch-up. It is fetched with an installation token, kept outside anything served publicly, and deleted when its Repository is removed or archived. Dependency folders are never read.
- **Three read-only tools in the GitHub bundle:** `code.tree` (the files under a path), `code.read` (a file, or a range of lines) and `code.search` (ripgrep over the working copy, with a cap on matches). All code, no model call. What they return is outside text, wrapped like every other synced text and marked `ReadsOutsideText`.
- **Not indexed.** Source isn't chunked, embedded or searched with memory. It changes on every push, and a fresh read is exact and costs nothing.
- **Private repositories stay private.** The working copies live only on Donna's server, under the same backups and access as her database.

### Mockups

A mockup is made where the code is, so it uses the app's real components and theme. Orc already makes mockups this way in `/orc:ship` (a self-contained, interactive HTML page per screen, every state reachable, changed regions marked); the task skills reuse it.

1. **In the chat**, Josh or Donna says the task needs a mockup. The spec should already say which screens and states; if it doesn't, that's settled first.
2. **`/orc:task-mockup 42`** in Claude Code, wherever Josh is working (his Mac or a cloud session). It reads the task from `GET /code-tasks/42`, reads the real pages and components, and writes one HTML mockup per screen. Josh and Claude tune it there, as many rounds as it takes. A mockup sent earlier comes back down first, so a second session picks up where the first left off.
3. **`/orc:task-update 42`** sends the mockup to Donna (`POST /code-tasks/42/files`): each page's HTML, a screenshot of each state, and a short note of anything decided while tuning that the spec doesn't say yet (a state added, copy changed). Sending again replaces the earlier set; every page keeps its versions.
4. **Back in the chat**, the next time the task comes up Donna lists what arrived and walks through the note. They fold it into the spec, and Josh marks the task ready.

Donna shows a mockup's screenshots in the chat and its HTML in the file viewer. `/orc:task-build` gets the HTML and screenshots from the API, builds against them, and puts mockup and result side by side in the PR.

The task stays `draft` throughout. No status for "mockup in progress": the queue doesn't need one.

### Importing the backlog

Done in the chat, not as a job. Josh asks Donna to go through a repository's open Issues, which she has already synced, and they turn each into a Code Task together, the way they'd write one from scratch: `idea` for most, a spec for the few that are next. Nothing special is built for it: it's the ordinary `code_task.create` tool reading synced Issues. Closing the issues on GitHub is Josh's, by hand; Donna gets no new write for a one-off.

### Data model

| Table | Columns and notes |
|---|---|
| `code_tasks` | `project_id`; `repository_id` (null only on a parent); `parent_id` (self, null); `title`; `tier`; `risk`; `status`; `position`; `spec_file_id` (Files, so every edit is versioned); `pull_request_id` (null); `session_id` and `session_url` of the latest run; `question` (the blocked question, null); `attempts`; `status_changed_at`. A task's repository must belong to its project |
| `code_task_dependencies` | `code_task_id`, `depends_on_id`; primary key on both; cycles refused in code |
| `code_task_files` | `code_task_id`, `file_id`, `kind` (`mockup`, `screenshot`, `note`): what `/orc:task-update` sent. A mockup page sent again updates the same File, so it gets a new version instead of a second copy |

Status changes go through the action service, so they're in the log like everything else Donna changes.

### API

Under `/api/v1`, JSON. One small set for Orc's three task skills, with its own token. `next`, `claim`, `pull-request`, `blocked` and `ready` are the build run's; `GET /code-tasks/{id}` and the two `files` routes are also the mockup skills':

| Endpoint | Detail |
|---|---|
| `GET /code-tasks/next` | The next eligible task, or `204`. |
| `GET /code-tasks/{id}` | Title, tier, risk, repository, spec markdown, attachment list, dependencies, the PR if there is one. |
| `GET /code-tasks/{id}/files/{file}` | One attachment's bytes, so the run only ever needs to reach Donna's host. |
| `POST /code-tasks/{id}/files` | `/orc:task-update`: the mockup pages, their screenshots and the note. Accepted only while the task is `idea` or `draft`. |
| `POST /code-tasks/{id}/claim` | `ready`/`revise` → `building`. `409` if it's already claimed or no longer eligible. |
| `POST /code-tasks/{id}/pull-request` | The PR number and URL and the session URL. Idempotent. |
| `POST /code-tasks/{id}/blocked` | The question. `building` → `blocked`; pushes it to Josh. |
| `POST /code-tasks/{id}/ready` | The run finished: the PR is ready and CI is green. Donna still checks the webhook's view before moving the task to `review`. |

The web app gets read-only `GET /code-tasks` and `GET /code-tasks/{id}` under the normal session auth, for the chat to link to. No board.

### Security

- **The run's token can only reach the task endpoints.** `donna:token` gains `--abilities=code-tasks`. Sanctum gives a token made without abilities `*`, so the change is two-sided: the code-task routes require `code-tasks`, and every other route requires `*`. Otherwise a code-task token would read everything. A test fails if any route outside the code-task set accepts a `code-tasks` token.
- **The token lives in the cloud environment as a network secret** for Donna's host, never in an environment variable (those are stored in plain text and shown in approval prompts). Donna's base URL is a plain environment variable. Donna's host goes on the environment's network allowlist.
- **The mockup skills run where Josh works.** In a cloud session they use the same network secret. On his Mac the token sits in Claude Code's user settings as an environment variable, which is plain text on his own machine, like any CLI's token; the `code-tasks` ability is what limits the harm if it leaks. `donna:token` gains a `--revoke` option, so a leaked token can be killed and a new one minted.
- **The `/fire` token is a Credential** of a new `claude-code` Integration, encrypted and written only by its setup command, like GitHub's.
- **What the run sends back is untrusted.** The blocked question and anything read from the PR reach the model inside the same delimiters as all synced GitHub text (`SyncedText`).
- **A marker proves nothing on its own.** A PR or comment only counts as Orc's when `Orc::wrote()` agrees.

### Cost

Nothing returns tokens or dollars for a cloud run. Each run records a `costs` row with the trigger, task and duration, and no token figures. Josh sees real usage only at claude.ai/settings/usage. The task's budget is in attempts and runs, not USD: Orc stops after a fixed number of failed CI attempts and asks, and Donna won't fire a task that has already been run three times without reaching `review` until Josh says go. Decided 2026-12-03. The aim isn't to save usage for Josh's own sessions (those move to Donna too) but to make sure a stuck run doesn't spend what another task could use. The Vision's cost rule carries the exception.

### What happened to Jobs and Workers

The old Phase 6 introduced Jobs, Workers and durable workflows for code work. With specs locked before a run starts, there are no gates mid-run, and a task's state is a row moved by the API and the webhook. No long-lived workflow is needed. Jobs, Workers and durable workflows move to Phase 7 (Presence), the first phase that needs them; decided 2026-12-03. Per-job budgets go with them; the attempt budget above covers code work. The only effect here: until Phase 7, "what are you working on?" covers Code Tasks only.

### Orc changes in Donna

`App\Integrations\GitHub\Orc` gains the `task` and `question` markers and the task ID from `<!-- orc:task 42 -->`. Its label parsing (`labels()`, `publishedLabels()`) goes: labels aren't part of this design, and Orc never published the table. `idea()` goes too: it writes an issue in Orc's `idea` format, and Donna no longer files ideas as issues. An idea is an `idea` Code Task.

### Docs this changes

Applied on 2026-12-03:

1. **`vision.md` → Code Work:**
   - "Josh triggers, Donna tends" and "Unattended runs" become: specs and the queue live in Donna; ready tasks run unattended as cloud scheduled tasks with `/orc:task-build`; mockups are made with `/orc:task-mockup` and sent back with `/orc:task-update`.
   - "Orc merges its own pull requests" no longer applies to Donna's work. `/orc:task-build` never merges; `/orc:ship` still does, in Josh's own sessions.
   - The stack table's **Code worker** row changes from "headless on a droplet" to cloud scheduled tasks.
2. **`vision.md` → No workarounds / Running costs:**
   - Cloud scheduled tasks are an Anthropic-provided headless channel, so they keep to "no workarounds". They draw from the main Max pool, not an Agent SDK credit Donna can read.
   - The API-key fallback is designed for but not built: one code-worker interface with the cloud-task driver now and a headless-with-an-API-key driver only if the first goes away.
3. **`vision.md` → Cost tracking:** code-work runs record runs and minutes, not tokens or USD.
4. **`vision.md` → Self-hosted:** code work runs on Anthropic's infrastructure. Claude Code already did for interactive work.
5. **`phases.md` → Phase 6:**
   - Rename it to Tasks + Code Work.
   - Drop the Orc labels bullet and the checkpoint bullet (no mid-run gates).
   - Move Jobs, Workers, durable workflows and per-job budgets to Phase 7.
   - New done-when: Josh can mark a spec ready and come back to a reviewable PR.
6. **`domain.md`:**
   - Add **Code Task** (with its statuses, parent and dependencies) under Code projects.
   - Add the invariants: only Josh sets `ready` and `revise`; at most one task `building`; a task's repository belongs to its project; Donna and `/orc:task-build` never merge.
   - Note that Issue is now the old backlog, read-only, and not where new work is tracked.
7. **`CLAUDE.md`:** the stack table's Code worker row, and the GitHub row for reading code.

### Testing

Feature tests through the endpoints, the webhook and the chat tools, with GitHub answered from fixtures and `/fire` faked:

- `next` order: `revise` first; dependencies; position; nothing while something is building.
- claim races: two claims, one wins, the other gets `409`.
- a cycle is refused when a dependency is added.
- the webhook's status changes in the table above, including a marker from an account that isn't Orc's (ignored).
- `code_task.ready` and `code_task.go` run only on Josh's word, and wait when the reply read outside text.
- a `code-tasks` token is refused everywhere outside the code-task routes.
- the stall report.
- mockup upload: refused once a task is `ready`; a page sent again becomes a new version of the same File; the note reaches the model as outside text.
- `code.read` and `code.search` against a fixture repository: paths outside the working copy refused, match cap honoured, output wrapped as outside text.

The parts only a real run can show (a real `/fire`, the run reaching Donna through the network secret, an empty-commit PR on GitHub) are listed for Josh to check in `verify-setup.md`.

### Risks to check early

- **The cloud scheduled task works as documented:** it fires through the API, attaches several repositories, can run Orc's skill, and stays within limits on Max. This is the first thing to prove, with a throwaway task.
- **GitHub accepts a PR whose only commit is empty.** If it doesn't, Orc falls back to a temporary spec file.
- **Built screenshots in the PR body** need a URL GitHub can show for a private repo. Not solved yet (hexbyte#45).

### First real test

Run one small real task through the whole loop with the least that works: spec, ready, run, draft PR, review, merge, next. Donna suggested preset discounts for Fibermade, but Josh doesn't want Fibermade work right now. Pick another task when ready.

---

### Open questions

None open. Settled 2026-12-03: Donna reads all code ([Reading the code](#reading-the-code)); tests first on every tier but `trivial`; the backlog becomes Code Tasks in the chat and Josh closes the issues by hand; `Orc::idea()` goes; Jobs, Workers and durable workflows move to Phase 7; budgets are attempts, not dollars.
