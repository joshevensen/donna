# Phase 6 — Tasks + Code Work

Josh and Donna write specs together. Claude Code builds them unattended, in dependency order, while Josh is doing something else, and leaves a pull request for him to review and merge. Specs, ordering and status live in Donna, not on GitHub. GitHub is only where the code and the pull requests are. Scope is in [`phases.md`](../phases.md); concepts in [`domain.md`](../domain.md); the GitHub sync this watches pull requests through is [`phase-4.md`](phase-4.md); the approvals it gates "ready" with are [`phase-5.md`](phase-5.md). The Orc side is [hexbyte#45](https://github.com/joshevensen/hexbyte/issues/45).

**Status:** approved by Josh on 2026-12-04, after a last review (below), and built the same day; the shapes the build settled are under [API](#api) and [Reading the code](#reading-the-code). Rewritten from scratch on 2026-12-03 from Josh's discussions with Donna (Dec 2–3) and with Claude Code (Dec 3). This replaces the earlier draft, which handed Orc specced GitHub issues and tracked them with labels. Josh answered the first round of open questions on 2026-12-03 (Donna reads all code; tests first; the backlog becomes Code Tasks in the chat; `Orc::idea()` goes), and the Vision, `phases.md`, `domain.md` and `CLAUDE.md` were updated to match; see [Docs this changes](#docs-this-changes). On 2026-12-03 Josh also settled the last two: Jobs and Workers move to Phase 7, and budgets are attempts. On 2026-12-04 Josh answered Donna's review of this doc: one task per repository at a time, several repositories at once; no spec in the PR; parent and child tasks cut; build without a spike first; built screenshots go to Donna, not the PR; the branch name is the run's choice. The four fixes she asked for are in too (a way out of `building`, revision comments only from Josh, separate run routes, `attempts` counted at claim). The same day's last review cut the attempt budget (every way out of `building` already waits for Josh), moved the fallback from an hourly cloud schedule to Donna's own scheduler, and closed the gaps listed under [Last review](#last-review-2026-12-04); the setup steps are in [`code-runs.md`](../instructions/code-runs.md).

**Since then:** [Phase 6.1](phase-6.1.md) (2026-12-05) moved the three skills out of Orc into Donna's own plugins (`/donna:mockup`, `/donna:update`, `/donna-run:build`), the API from `/api/v1/orc` to `/api/v1/plugins`, and the markers from `orc:` to `donna:`; made `session_url` optional at claim; and made `GET …/code-tasks/{id}?run_id=…` answer `409` once the run no longer holds the task. The skill names, paths and markers below are kept as Phase 6 had them.

---

## User Stories

### Writing a spec

- I tell Donna what I want built. She proposes a tier, interviews me, and writes the spec as we go: the goal in my words, the decisions with what was rejected, acceptance criteria I can test, and what's out of scope. I decide; she writes.
- Once I've said ready, the spec doesn't change under a run. If I want to change it, it goes back to draft and I say ready again.
- When a task needs a mockup, either of us says so. I go to Claude Code, run `/orc:task-mockup 42`, and it builds a first mockup from the task's spec and the real code; we tune it together there. `/orc:task-update 42` sends the mockup to Donna. When I come back to her, she knows the mockup arrived and what changed while we tuned it, and we finish the spec and mark it ready together.
- Donna can read all of the code in my repositories, so her questions and the spec fit what's actually there. When she still can't answer something, she says so instead of guessing, and the question is settled before the spec locks.
- Every edit to a spec is kept, so I can see what changed and when.
- I only spec the next three to five tasks. The rest stay ideas.

### The queue

- I say "ready" and the task joins the queue. Only I can do that. Donna can't mark her own spec ready.
- A task can depend on others. It doesn't start until they're merged. If I drop one that others wait on, the queue says so instead of waiting forever.
- Work that spans repositories is one task per repository, linked by dependencies.
- "What's next?" or "what are you working on?" shows the queue: what's building, what's waiting on me, what's blocked and why, and what's next.
- One task per repository at a time: once a task starts, nothing else in its repository starts until that task is done (merged) or I drop it, even while it waits for my review. Different repositories build at the same time.
- I can reorder the queue by telling her.

### Building

- Once a task is ready, it starts without me opening Claude Code. Claude Code opens a draft PR first, builds, gets CI green and marks the PR ready.
- If it gets stuck, it asks one specific question on the PR and stops. Donna sends me a push notification with the question. It never guesses.
- If a run stalls, Donna tells me. When I say stop, the task leaves `building`; when I say go, it's queued again.
- It never merges. Neither does Donna.

### Review

- The PR reads in two minutes: the outcome, each acceptance criterion with the test that proves it, deviations from the spec, what to read closely, and what only I can check.
- For a `ui` task, the run sends Donna screenshots of what it built, and she shows them beside the mockup in the chat.
- When I comment on the PR, nothing happens until I tell Donna to go. Then the same PR is revised, from my comments only.
- When I merge, the task is done and whatever was waiting on it starts.

### The old backlog

- I ask Donna to go through a repository's open issues, and we turn each into a task in the chat, the way we'd write one from scratch. I close the issues on GitHub myself.

### Not in this phase

- Merging, ever.
- Boards, labels, comment threads, notifications beyond the push for a question, due dates, estimates. The queue needs none of them.
- Two tasks in one repository at once.
- Parent and child tasks. Work across repositories is separate tasks with dependencies.
- The spec in the PR. It lives in Donna; the run reads it from the API.
- Donna making mockups herself. Mockups are made in Claude Code, where the code is.
- Jobs, Workers and durable workflows: moved to Phase 7 (see [What happened to Jobs and Workers](#what-happened-to-jobs-and-workers)).

---

## Design

### What's decided and why

- **Specs live in Donna, not in the repo or in issues.** Ordering and status never go through git, so no branch conflicts and no stream of commits to `main`. Claude Code can't reach GitHub Projects, which is what ruled GitHub out for ordering.
- **Keep it thin.** The test for every feature is: does the runner need it to order and run the queue? If not, it isn't built. If Josh catches himself designing a board view, stop.
- **Plain markdown.** A spec is a markdown File. Leaving Donna is an export.
- **Spec just in time.** Only the next three to five tasks get a full spec. A spec written weeks ahead goes stale against the code.
- **The spec stays in Donna.** The PR carries only the `orc:task` marker; anything that needs the spec reads it from the API. Donna's database backups are what protect specs.
- **Three new Orc skills, all reading from and writing to Donna's API:** `/orc:task-mockup` (Josh, interactive: make a task's mockup), `/orc:task-update` (Josh, interactive: send it back to Donna) and `/orc:task-build` (unattended: build a ready task). The existing Orc skills stay for Josh's own work outside Donna.
- **Done is a green PR.** Josh merges.
- **The concept is a Code Task.** `domain.md` already has Task: Josh's own to-dos, with Nudges, arriving in Phase 7. A unit of code work is a **Code Task** (`code_tasks`), so the two never share a table or an API. Josh still just says "task", and the PR title reads `Task 42: {title}`; Donna knows which he means from context. The branch name is whatever the run picks: nothing reads it.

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
7. **Open questions**: what Donna couldn't settle from the code or from Josh. Empty, or absent, before the task can be marked ready: `code_task.ready` is refused while this section has an item, so the rule is code's, not the prompt's.

**The spec is locked once it's ready.** `file.edit` on a spec is accepted while the task is `idea`, `draft` or `blocked` (an answer to the run's question can go into the spec; the next run reads it fresh). Editing a `ready` task's spec moves it back to `draft`, so Josh says ready again. While a run holds the task (`building`, `review`, `revise`) or it is `done` or `dropped`, the edit is refused: Josh stops it first, or comments on the PR.

**Size check:** if it won't produce a PR Josh can review in about ten minutes, split it into separate tasks with dependencies.

### Statuses

| Status | Meaning | Set by |
|---|---|---|
| `idea` | a line, no spec | Donna or Josh |
| `draft` | spec being written | Donna |
| `ready` | locked and queued | **Josh only** |
| `building` | a run has claimed it | the run, through the API |
| `blocked` | the run asked a question and stopped, or Josh stopped it | the run, Donna from the PR, or **Josh** |
| `review` | the PR is ready and CI is green | Donna, from the webhook |
| `revise` | Josh said go on his review comments | **Josh only** |
| `done` | the PR merged | Donna, from the webhook |
| `dropped` | not doing it | Josh |

Out of `building`, besides the run's own reports: Josh's stop (`code_task.stop`) moves it to `blocked` with the reason "stopped", and his go then queues it again. This is the way out of a stall.

### The queue

- `next` is code, not a model call:
  1. One task per repository. A repository is busy from the moment one of its tasks is claimed until that task is `done` or `dropped`: through `building`, `blocked`, `review` and `revise`. Nothing else in it is handed out meanwhile, apart from that task's own `revise` (the same PR). Decided 2026-12-04. This keeps a second PR from branching off `main` without the first one's unmerged work.
  2. Different repositories build at the same time, up to a configured number of runs at once (`DONNA_CODE_RUNS`, default 2). Set to 1, the queue runs one task at a time across all repositories; that's the fallback if parallel runs don't work on Max.
  3. `revise` tasks come before `ready` ones.
  4. A `ready` task is eligible only when every task it depends on is `done`.
  5. Then by position, which Josh sets by telling Donna.
- Dependency cycles are refused when a dependency is added.
- Dropping a task leaves the tasks that depend on it alone. They show in the queue as waiting on a dropped task, and Donna says so when Josh asks what's next, until he removes the dependency or drops them too.
- Donna never puts a task back in the queue on her own. Every way out of `building` except `review` (a question, a stop, a closed PR) waits for Josh's go, so a stuck task can't keep spending runs.
- A `blocked` task leaves the queue until Josh answers and says go. That sets it back to `ready`, or `revise` if it has a PR.
- When a repository becomes free, Donna fires a run ([How a run starts](#how-a-run-starts)).

### How a run starts

Code work runs as a **Claude Code cloud scheduled task** (Anthropic's docs: code.claude.com/docs/en/routines). One scheduled task holds all of Josh's code repositories, a cloud environment and a saved prompt that runs `/orc:task-build`. Every run is a full Claude Code session on Anthropic's infrastructure, drawn from the Max subscription.

- **The API trigger is the only trigger.** When Josh marks a task ready or says go, and when a repository becomes free, Donna POSTs to the scheduled task's `/fire` endpoint with the task ID in `text`, but only when `next` would hand out a task and fewer runs than `DONNA_CODE_RUNS` are going. She records `fired_at` on the hinted task. Each fire starts a full session, so she never fires one with nothing to do.
- **The fallback is Donna's own scheduler, not a cloud schedule.** Every 15 minutes a Laravel scheduled command fires again for an eligible task that was fired but not claimed within 15 minutes (the run never started: usage ran out, the fire failed, or the run took another task), and fires for any eligible task in a free repository that nothing fired. A task fired three times without a claim is fired at most hourly after that, and Donna tells Josh once that runs aren't starting. Decided 2026-12-04: an hourly cloud schedule would start a session every hour to find nothing to do, about 24 a day from the Max pool.
- **Runs going** are tasks in `building` plus tasks fired in the last 15 minutes and not yet claimed.
- **The run asks Donna for its task** (`GET /orc/code-tasks/next`) and claims it. The ID in the fire payload is a hint only: `text` arrives marked as untrusted, and the work itself always comes from Donna's API. Two runs racing for the same task can't both build it, because only one claim succeeds.
- **The run tells Donna its own session.** The claim carries the session's ID and URL, and Donna stores them on the task it claimed. She doesn't take them from the fire's response: the run may claim a different task than the hint named.

- **If the feature doesn't work, Josh runs `/orc:task-build` by hand** in a Claude Code session. Nothing else changes: the run gets its task from the API either way. Decided 2026-12-04, instead of a spike before approving this doc.

*Facts here are from Anthropic's docs as of 2026-11-28. The feature is a research preview, so recheck before building:* 30 API fires an hour per task and 100 per account; the schedule is hourly at most; there is no API for a run's status or token use; each fire starts a new session, with no idempotency key; and when usage runs out, runs are rejected until the window resets (or bill as overage if usage credits are on).

### How a run builds (`/orc:task-build`, hexbyte#45)

1. Claim the task, sending the session's ID and URL. The claim returns a run ID that every later call carries; a call from a run that no longer holds the task (Josh stopped it) gets `409`, and the run ends.
2. Open a draft PR straight away, from an empty commit, on a branch of the run's choosing: title `Task 42: {title}`, body starting `<!-- orc:task 42 -->`. No spec in the body. Report the PR to Donna. From here the PR is how the run talks to Josh.
3. Write tests from the acceptance criteria first, then build until they pass (every tier but `trivial`). Check at the tier's level, then get CI green within a fixed number of attempts.
4. For a `ui` task, screenshot every state the mockup has and send them to Donna (`POST /orc/code-tasks/42/files`, kind `result`).
5. Rewrite the PR body for review, keeping the marker, then mark the PR ready. Never merge.
6. When stuck: post a PR comment starting `<!-- orc:question -->` with one specific question, call Donna's blocked endpoint with the same question, and end the run.
7. A `revise` run reads the comments and review threads since its last push **from Josh's login only**, skipping any that carry an `orc:` marker (the run's own, which post as Josh too). Everything else on the PR is ignored: on a public repository anyone can comment, and the run can push code. It fixes them on the same branch, replies to each with a comment starting `<!-- orc:reply -->` (so the next revision skips it), and marks the PR ready again.

### Watching the PR

Phase 4's webhook already syncs pull requests, comments and checks. Donna links a PR to its task from the `orc:task` marker, accepted only from an account Orc posts from (`Orc::wrote()`). Runs post as Josh, so in practice that check is Josh's login: the marker proves the PR came from his account (him or a run), not that a run wrote it. That's enough, since no one else can post as him. The `Task 42:` title is for Josh to read; the marker is what counts. The API report is a second path, so a failed call loses nothing.

| On GitHub | The task becomes |
|---|---|
| PR opened, draft | stays `building`; PR linked |
| `orc:question` comment from Orc | `blocked`, with the question; push to Josh, once per question whether the comment or the `blocked` call arrives first |
| ready and CI green, whichever arrives last | `review`; Donna reports in her voice, with the link. Checked again on every PR and check event, since the PR is often marked ready before CI finishes. A repository with no workflow files in its working copy has no CI, and counts as green once the PR is ready |
| CI turns red on a task in `review` | stays `review`; Donna tells Josh, and his go sends it to `revise` |
| Josh comments or requests changes | stays `review`; Donna notes it and waits for his go |
| merged | `done`; dependents become eligible; the repository is free; Donna fires the next run |
| closed without merging | `blocked` with reason "PR closed", for Josh to decide; the repository stays busy until he says go or drops it |

**Stalls:** a task `building` with no push or PR activity for two hours since its claim or its last activity (`DONNA_CODE_STALL_HOURS`) is reported as stalled, with its session link. Donna doesn't retry it on her own. Josh says stop (`code_task.stop`: to `blocked`), then go when he wants it run again.

### Writing specs with Donna

- Spec sessions run in the web chat. Donna proposes the tier, interviews, and edits the spec File as answers come in. Tools: `code_task.create`, `code_task.update` (title, tier, risk, dependencies, position), and `file.edit` for the spec body. All of them are internal Actions.
- **Ready, go and stop are Josh's word.** `code_task.ready`, `code_task.go` and `code_task.stop` are Action Types in the "permanent, on his word" tier: they run when Josh says so in the reply, and wait for a tap when the reply read outside text. They are never offered for trust. The model can't mark a task ready on its own initiative, and no rule about it is left to the prompt. `code.read` reads outside text, so a "ready" in a reply where Donna read code first waits for a tap. That's intended; expect it in spec sessions.
- **Mockups** are made in Claude Code, not in the chat ([Mockups](#mockups)). Donna's part is noticing a task needs one, saying so, and folding what comes back into the spec.
- **Code facts:** Donna reads the source herself ([Reading the code](#reading-the-code)). When a spec needs a fact she still can't settle, it goes into the spec as an open question, and the spec can't lock until it's answered.

### Reading the code

Donna needs to see all of the code in every synced repository, not only its docs, to write specs that fit it. Decided 2026-12-03.

- **No new GitHub permission.** The App already has Contents read-only on every repository (Phase 4 used it only for markdown). Nothing is written.
- **A working copy per repository on Donna's server**, shallow, on the default branch only, refreshed when GitHub sends a `push` to it and at the hourly catch-up. It is fetched with an installation token, kept outside anything served publicly, and deleted when its Repository is removed or archived. Dependency folders are never read.
- **Three read-only tools in the GitHub bundle:** `code_tree` (the files under a path), `code_read` (a file, or a range of lines) and `code_search` (ripgrep over the working copy, with a cap on matches). Tool names can't contain a dot, so the build uses underscores. All code, no model call. What they return is outside text, wrapped like every other synced text and marked `ReadsOutsideText`.
- **Not indexed.** Source isn't chunked, embedded or searched with memory. It changes on every push, and a fresh read is exact and costs nothing.
- **Private repositories stay private.** The working copies live only on Donna's server, under the same backups and access as her database.

### Mockups

A mockup is made where the code is, so it uses the app's real components and theme. Orc already makes mockups this way in `/orc:ship` (a self-contained, interactive HTML page per screen, every state reachable, changed regions marked); the task skills reuse it.

1. **In the chat**, Josh or Donna says the task needs a mockup. The spec should already say which screens and states; if it doesn't, that's settled first.
2. **`/orc:task-mockup 42`** in Claude Code, wherever Josh is working (his Mac or a cloud session). It reads the task from `GET /orc/code-tasks/42`, reads the real pages and components, and writes one HTML mockup per screen. Josh and Claude tune it there, as many rounds as it takes. A mockup sent earlier comes back down first, so a second session picks up where the first left off.
3. **`/orc:task-update 42`** sends the mockup to Donna (`POST /orc/code-tasks/42/files`): each page's HTML, a screenshot of each state, and a short note of anything decided while tuning that the spec doesn't say yet (a state added, copy changed). Sending again replaces the earlier set; every page keeps its versions.
4. **Back in the chat**, the next time the task comes up Donna lists what arrived and walks through the note. They fold it into the spec, and Josh marks the task ready.

Donna shows a mockup's screenshots in the chat and its HTML in the file viewer. `/orc:task-build` gets the HTML and screenshots from the API and builds against them. It sends screenshots of the result back to Donna (kind `result`), and when the task reaches `review` she shows them beside the mockup's in the chat, as images Josh can open in the file viewer. The PR carries no images, so a private repository's image URLs are no longer a problem.

The task stays `draft` throughout. No status for "mockup in progress": the queue doesn't need one.

### Importing the backlog

Done in the chat, not as a job. Josh asks Donna to go through a repository's open Issues, which she has already synced, and they turn each into a Code Task together, the way they'd write one from scratch: `idea` for most, a spec for the few that are next. Nothing special is built for it: it's the ordinary `code_task.create` tool reading synced Issues. Closing the issues on GitHub is Josh's, by hand; Donna gets no new write for a one-off.

### Data model

| Table | Columns and notes |
|---|---|
| `code_tasks` | `project_id`; `repository_id`; `title`; `tier`; `risk`; `status`; `position`; `spec_file_id` (Files, so every edit is versioned); `pull_request_id` (null); `run_id`, `session_id` and `session_url` of the latest claim (sent by the run); `fired_at` and `fires` (unclaimed fires since the last claim, for the scheduler's back-off); `question` (the blocked question, null); `status_changed_at`. A task's repository must belong to its project |
| `code_task_dependencies` | `code_task_id`, `depends_on_id`; primary key on both; cycles refused in code |
| `code_task_files` | `code_task_id`, `file_id`, `kind` (`mockup`, `screenshot`, `note`, `result`): what `/orc:task-update` sent, and the run's screenshots of what it built. A mockup page sent again updates the same File, so it gets a new version instead of a second copy |

Status changes go through the action service, so they're in the log like everything else Donna changes.

`costs` gains a nullable `duration_seconds`, and a code run's row has no tokens and `usd` 0 with provider `claude-code`; the cost report shows those rows as runs and minutes, never as $0 spent ([Cost](#cost)).

### API

Under `/api/v1/orc`, JSON. One small set for Orc's three task skills, with its own token, under a prefix of its own so no route is shared with the web app. `next`, `claim`, `pull-request`, `blocked` and `ready` are the build run's; `GET /orc/code-tasks/{id}` and the two `files` routes are also the mockup skills'. Every call after `claim` carries the run ID, and is refused with `409` when that run no longer holds the task:

| Endpoint | Detail |
|---|---|
| `GET /orc/code-tasks/next` | The next eligible task, or `204`. |
| `GET /orc/code-tasks/{id}` | Title, tier, risk, repository, spec markdown, attachment list, dependencies, the PR if there is one. |
| `GET /orc/code-tasks/{id}/files/{file}` | One attachment's bytes, so the run only ever needs to reach Donna's host. |
| `POST /orc/code-tasks/{id}/files` | `/orc:task-update`: the mockup pages, their screenshots and the note, accepted only while the task is `idea` or `draft`. Or the build run's `result` screenshots, accepted only from the run holding the task. |
| `POST /orc/code-tasks/{id}/claim` | The session's ID and URL. `ready`/`revise` → `building`; clears `fired_at`; returns the run ID. `409` if it's already claimed or no longer eligible. |
| `POST /orc/code-tasks/{id}/pull-request` | The PR number and URL. Idempotent. |
| `POST /orc/code-tasks/{id}/blocked` | The question. `building` → `blocked`; pushes it to Josh, unless the webhook already did for this question. |
| `POST /orc/code-tasks/{id}/ready` | The run finished: the PR is ready and CI is green. Donna still checks the webhook's view before moving the task to `review`. |

**The shapes, as built.** Bodies are JSON except the files upload, which is multipart.

- **A task** (`next`, `GET {id}`, `claim`): `{"data": {id, label, title, tier, risk, status, repository: {owner, name, full_name, default_branch, url}, spec, files: [{id, kind, name, mime, size_bytes, version, url}], dependencies: [{id, title, status}], pull_request: {number, url, state, draft, head_branch} | null}}`. A file's `kind` is `mockup`, `screenshot`, `note` or `result`, and `url` is its `GET …/files/{file}`.
- **`claim`** takes `{session_id, session_url}` (an `https` URL) and returns the task with `run_id` beside `data`.
- **`pull-request`** takes `{run_id, number, url}`; **`blocked`** takes `{run_id, question}`; **`ready`** takes `{run_id}`. Each returns the task. A second report of what is already true (the same question, or `ready` once in `review`) is accepted from that run.
- **`files`** takes `files[n][kind]` and `files[n][file]`, and `run_id` for `result`. A set is either the mockup (pages as `mockup`, `screenshot`s, at most one `note`) or `result` screenshots, never both. A page with the same name as an earlier one, and the note, become new versions; the rest of the earlier set is removed. `409` when the task is past `draft` (mockup) or the run doesn't hold it (`result`); `422` for a file Donna can't take.
- **`409`** also when `claim` loses the race or the task is no longer eligible, and for any `run_id` that no longer holds the task.

The web app gets read-only `GET /api/v1/code-tasks` and `GET /api/v1/code-tasks/{id}` under the normal session auth, for the chat to link to. No board. They are separate routes from the run's, under the ordinary `*` rule.

### Security

- **The run's token can only reach the task endpoints.** `donna:token` gains `--abilities=code-tasks`. Sanctum gives a token made without abilities `*`, so the change is two-sided: the routes under `/api/v1/orc` require `code-tasks` and accept no other token or session, and every other route requires `*`. Otherwise a code-task token would read everything. A test fails if any route outside `/api/v1/orc` accepts a `code-tasks` token.
- **The token lives in the cloud environment as a network secret** for Donna's host, never in an environment variable (those are stored in plain text and shown in approval prompts). Donna's base URL is a plain environment variable. Donna's host goes on the environment's network allowlist.
- **The mockup skills run where Josh works.** In a cloud session they use the same network secret. On his Mac the token sits in Claude Code's user settings as an environment variable, which is plain text on his own machine, like any CLI's token; the `code-tasks` ability is what limits the harm if it leaks. `donna:token` gains a `--revoke` option, so a leaked token can be killed and a new one minted.
- **The `/fire` URL and token are a Credential** of a new `claude-code` Integration, encrypted and written only by its setup command (`donna:claude-code`), like GitHub's.
- **What the run sends back is untrusted.** The blocked question and anything read from the PR reach the model inside the same delimiters as all synced GitHub text (`SyncedText`).
- **A revision run reads only Josh's comments.** The run can push code, and on a public repository like `ptrnformat` anyone can comment; a stranger's comment must never reach it as instructions. `/orc:task-build` reads comments and review threads from Josh's login only (hexbyte#45).
- **A marker proves nothing on its own.** A PR or comment only counts as Orc's when `Orc::wrote()` agrees, which in practice means Josh's login (see [Watching the PR](#watching-the-pr)).

### Cost

Nothing returns tokens or dollars for a cloud run. Each claim records a `costs` row with the task as its trigger and no token figures; its `duration_seconds` is filled in when the run reports `ready` or `blocked`, and stays empty for a run that died, since nothing reports its end. Josh sees real usage only at claude.ai/settings/usage. The budget is in attempts, not USD: Orc stops after a fixed number of failed CI attempts and asks, and Donna never re-queues a task herself, so every failed run waits for Josh. Decided 2026-12-03; the separate three-claims limit was cut on 2026-12-04, because with no automatic re-queue it could never be reached. The aim isn't to save usage for Josh's own sessions (those move to Donna too) but to make sure a stuck run doesn't spend what another task could use. The Vision's cost rule carries the exception.

### What happened to Jobs and Workers

The old Phase 6 introduced Jobs, Workers and durable workflows for code work. With specs locked before a run starts, there are no gates mid-run, and a task's state is a row moved by the API and the webhook. No long-lived workflow is needed. Jobs, Workers and durable workflows move to Phase 7 (Presence), the first phase that needs them; decided 2026-12-03. Per-job budgets go with them; the attempt budget above covers code work. The only effect here: until Phase 7, "what are you working on?" covers Code Tasks only.

### Orc changes in Donna

`App\Integrations\GitHub\Orc` gains the `task`, `question` and `reply` markers and the task ID from `<!-- orc:task 42 -->`. Its label parsing (`labels()`, `publishedLabels()`) goes: labels aren't part of this design, and Orc never published the table. `idea()` goes too: it writes an issue in Orc's `idea` format, and Donna no longer files ideas as issues. An idea is an `idea` Code Task.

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
   - Add **Code Task** (with its statuses and dependencies) under Code projects.
   - Add the invariants: only Josh sets `ready` and `revise`; one task per repository at a time; a task's repository belongs to its project; Donna and `/orc:task-build` never merge.
   - Note that Issue is now the old backlog, read-only, and not where new work is tracked.
7. **`CLAUDE.md`:** the stack table's Code worker row, and the GitHub row for reading code.

Applied on 2026-12-04, with the last review:

8. **`vision.md` → Spend cap** and **`phases.md` → Phase 6:** the three-claims limit goes; the fallback is Donna's scheduler, not an hourly cloud schedule.
9. **`docs/instructions/`:** a new [`code-runs.md`](../instructions/code-runs.md) (ripgrep on the server, the run's token, the cloud environment and its network secret, Orc in cloud sessions, the scheduled task and its API trigger, `donna:claude-code`, the token on Josh's Mac); `DONNA_CODE_RUNS` and `DONNA_CODE_STALL_HOURS` in `environment-variables.md`; ripgrep in the `forge-server.md` recipe; a Code tasks section in `verify-setup.md`. They were written before the code, so the build checks them against what it ships and fixes any name that changed.

### Testing

Feature tests through the endpoints, the webhook and the chat tools, with GitHub answered from fixtures and `/fire` faked:

- `next` order: `revise` first; dependencies (a dropped dependency holds its dependents and says so); position; nothing from a busy repository (including one whose task is in `review` or `blocked`) while another repository's task is handed out; never more runs at once than configured, counting fired-but-unclaimed tasks.
- firing: only when `next` has a task; the scheduler re-fires an unclaimed task after 15 minutes, backs off to hourly after three, and tells Josh once.
- the spec lock: `ready` refused while Open questions has an item; editing a `ready` spec moves it to `draft`; editing while a run holds it is refused.
- claim races: two claims, one wins, the other gets `409`; a call carrying a run ID that no longer holds the task gets `409`.
- `code_task.stop` moves a `building` task to `blocked`.
- a cycle is refused when a dependency is added.
- the webhook's status changes in the table above, including a marker from an account that isn't Orc's (ignored), ready-before-CI, a repository with no CI, and one push per question across both paths.
- `code_task.ready`, `code_task.go` and `code_task.stop` run only on Josh's word, and wait when the reply read outside text.
- a `code-tasks` token is refused everywhere outside `/api/v1/orc`, and a session is refused inside it.
- the stall report.
- a code run's cost row: no tokens, its duration once the run reports.
- mockup upload: refused once a task is `ready`; `result` screenshots accepted only from the run holding the task; a page sent again becomes a new version of the same File; the note reaches the model as outside text.
- `code.read` and `code.search` against a fixture repository: paths outside the working copy refused, match cap honoured, output wrapped as outside text.

The parts only a real run can show (a real `/fire`, the run reaching Donna through the network secret, an empty-commit PR on GitHub) are listed for Josh to check in `verify-setup.md`.

### Risks to check early

- **The cloud scheduled task works as documented:** it fires through the API, attaches several repositories, can run Orc's skill (Orc is a plugin; whether a scheduled task's run loads it the way Josh's cloud sessions do is unverified, see [`code-runs.md`](../instructions/code-runs.md)), and stays within limits on Max, including runs in two repositories at once (if not, `DONNA_CODE_RUNS=1` and the queue runs one at a time; Josh, 2026-12-04). Not proved before building (Josh, 2026-12-04): if it fails, Josh runs `/orc:task-build` by hand.
- **GitHub accepts a PR whose only commit is empty.** If it doesn't, Orc falls back to a temporary spec file.

### First real test

Run one small real task through the whole loop with the least that works: spec, ready, run, draft PR, review, merge, next. Donna suggested preset discounts for Fibermade, but Josh doesn't want Fibermade work right now. Pick another task when ready.

---

### Last review (2026-12-04)

Josh approved the doc after these changes: the three-claims budget cut; the fallback moved to Donna's scheduler; the run sends its own session on claim; revision replies carry `orc:reply`; the spec locks at ready and `ready` is refused while it has open questions; a dropped dependency is shown, not waited on silently; `review` is worked out from both the ready flag and CI, whichever is last, with no CI counting as green; one push per question; `costs` gets a duration; and the setup instructions written ([`code-runs.md`](../instructions/code-runs.md)).

### Open questions

None open. Settled 2026-12-04: one task per repository, several repositories at once; no spec in the PR; no parent and child tasks; no spike before building; built screenshots go to Donna; branch names are the run's. Settled 2026-12-03: Donna reads all code ([Reading the code](#reading-the-code)); tests first on every tier but `trivial`; the backlog becomes Code Tasks in the chat and Josh closes the issues by hand; `Orc::idea()` goes; Jobs, Workers and durable workflows move to Phase 7; budgets are attempts, not dollars.
