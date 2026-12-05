# Phase 6.1 — Donna's own plugins

Donna's code-task skills leave Orc and become two Claude Code plugins in this repository: `donna` for the mockups Josh makes in his own sessions, and `donna-run` for the unattended build Donna fires. Orc goes back to being Josh's own workflow (`ship`, `idea`, `discuss`), with nothing of Donna's in it. Phase 6's design is unchanged except where this doc says so: [`phase-6.md`](phase-6.md).

**Status:** approved by Josh on 2026-12-05, and built the same day ([donna#23](https://github.com/joshevensen/donna/pull/23)). The second plugin keeps the name `donna-run` (Josh, 2026-12-05: not `task`, which already means a Code Task, a scheduled task and Claude Code's task tools).

**Why.** The first automated run (2026-12-05) failed at its claim: Donna answered `422`, "The session id field is required (and 1 more error)". Orc 2.2.0's `donna` script and Donna's Phase 6 API were built a day apart, in two repositories, against two different readings of the contract. The claim was only the first break. Every later call would have failed too:

| Call | Donna expects (as built) | Orc 2.2.0's script sends |
|---|---|---|
| `claim` | `{session_id, session_url}` | an empty body |
| `pull-request`, `blocked`, `ready` | `run_id` in the JSON body | the run ID in an `X-Orc-Run` header |
| `files` | `files[n][kind]` and `files[n][file]`, the note as a file | `pages[]`, `screenshots[]`, `results[]`, the note as a text field |
| `get` as a hold check | no run check: always `200` | expects `409` once the run no longer holds the task |
| a task | `{"data": {…, "repository": {owner, name, full_name, …}}}` | documents a bare object with `repository: "owner/name"` |

`code-runs.md` said the routes Orc calls "were checked against what shipped". They weren't. Two repositories that change separately will drift again, so the fix is to put the skills next to the API they call, where one PR changes both and a test checks one against the other.

---

## User Stories

- **Mockups.** In Claude Code, on my Mac or in a cloud session, I make a mockup for a task with `/donna:mockup 42`, tune it, and save it to Donna with `/donna:update 42` when I'm done. It works as `/orc:task-mockup` and `/orc:task-update` do today.
- **Runs.** When I mark a task ready, a run builds it and leaves a PR for me to review, as Phase 6 describes. This time the claim works.
- **Kept apart.** My own Orc sessions and Donna's runs share no skills. Changing Orc can't break a run, and my sessions don't offer a build skill that is only meant to run unattended.
- **No drift.** When Donna's API changes, her plugins change in the same PR, and a test fails if they disagree.

### Not in this phase

- **Builds by hand on the Mac.** `donna-run` is installed only in the `donna-runs` cloud environment (Josh, 2026-12-05). Phase 6's fallback, running the build by hand, still works in a cloud session on `donna-runs` if the scheduled task ever fails.
- **New mockup behavior.** The mockup skills carry over as they are (Josh, 2026-12-05).
- **Anything else in `donna`.** Mockups and saving them are all Josh wants from it in his own sessions (Josh, 2026-12-05). No "next task" or spec skills.

---

## Design

### What's decided and why

- **Two plugins, one marketplace, in this repository.** The repository is public, so `claude plugin marketplace add joshevensen/donna` works without credentials, in a setup script and on the Mac.
- **Forked from Orc, not dependent on it.** A plugin can only read its own folder (`${CLAUDE_PLUGIN_ROOT}`), so depending on Orc would mean reaching into Orc's install path for its build steps, and a change to Orc could still break a run. `donna-run` carries its own copy of the build steps and agents, written for unattended runs only. The cost: a fix to Orc's build steps doesn't reach `donna-run`, and the other way round (Josh, 2026-12-05: fork).
- **Donna's API stays as built, with two small changes** (below). The plugins are rewritten to match it, not the other way round: Phase 6's contract is the approved design and is tested.
- **No names shared with Orc.** Nothing has run yet, so no PR, comment or row carries a marker or an `orc` path. Renaming now costs nothing; later it would mean a migration of synced text.

### Layout

```
.claude-plugin/marketplace.json     the "donna" marketplace: both plugins
plugins/donna/                      Josh's sessions
  .claude-plugin/plugin.json
  skills/mockup/SKILL.md            was /orc:task-mockup
  skills/update/SKILL.md            was /orc:task-update
  scripts/donna                     the API client (same file as donna-run's)
  templates/                        working-style.md, mockup.html
plugins/donna-run/                  the runs Donna fires
  .claude-plugin/plugin.json
  skills/build/SKILL.md             was /orc:task-build
  scripts/donna, scripts/gh-rest
  templates/                        working-style.md (unattended), build.md, readiness.md,
                                    decisions.md, task-pr.md, pull-request-template.md
  agents/                           implementer, test-writer, review-correctness, review-quality,
                                    review-impact, review-security, finding-verifier,
                                    decision-auditor, deploy-risk-scanner, ci-debugger
```

Installed as `donna@donna` and `donna-run@donna`. Skills are `/donna:mockup`, `/donna:update` and `/donna-run:build`; agents are `donna-run:implementer` and so on. `conflict-classifier` stays behind: it only serves `/orc:ship`'s merge. `build.md` loses everything that only `ship` needs (the interview, issues, merging) and is written for one task, one PR, no merge.

Two things changed in the build (donna#23). There is no `pr.md`: it was `/orc:ship`'s PR body, with screenshots committed to the branch, and nothing in a run uses it (`task-pr.md` is the run's PR body, and screenshots go to Donna). And `.orc/decisions/` stays the one `orc` path a run touches: it is the repository's rule store whoever builds there, so a run reads `resolved.md` and records what it decided in `made.md`, as Orc's `task-build` did. Splitting it would make Josh's Orc sessions and Donna's runs learn separately.

Each plugin starts at `1.0.0`. The `CHANGELOG.md` at `plugins/` records both.

`plugins/` and `.claude-plugin/` are new top-level folders. Nothing in Laravel reads them, and they stay out of the deploy's build steps.

### The API client (`scripts/donna`)

One script, kept identical in both plugins; a test fails if the two copies differ. It speaks Donna's API as built ([phase-6.md → API](phase-6.md#api)):

- **`claim <id>`** sends `session_id` from `CLAUDE_CODE_REMOTE_SESSION_ID` (`cse_…`), falling back to `CLAUDE_CODE_SESSION_ID`, and `session_url` as `https://claude.ai/code/session_…` built from the `cse_` ID. The URL pattern was seen in a cloud session on 2026-12-05 *(unverified for a scheduled task's run)*. When there is no `cse_` ID, it sends no URL.
- **`--run RUN_ID`** puts `run_id` in the body of `pull-request`, `blocked`, `ready` and `files`, and in the query of `get`.
- **`files-post`** sends `files[n][kind]` and `files[n][file]`, the note as a file of kind `note`.
- **A dry run.** With `DONNA_DRY_RUN=1` the script prints the request it would send (method, path, query, body or multipart fields) as one JSON line and sends nothing. The contract test uses it.
- Everything else carries over: exit codes, the token never on a command line, `DONNA_URL` and `DONNA_TOKEN`.

### Donna's changes

- **The route prefix** `/api/v1/orc` becomes `/api/v1/plugins`, with the same middleware and the same `code-tasks` token ability. Controllers and resources move from `Orc` names to match.
- **`session_url` is optional at claim.** It is only shown to Josh (stop and stall messages, `TaskText`), and a run should never fail its claim because a link couldn't be built. `session_id` stays required.
- **`GET …/code-tasks/{id}?run_id=…` answers `409`** when that run no longer holds the task. That's the hold check `build` makes before every push and before marking the PR ready. Without `run_id` it reads as today, for the mockup skills.
- **Markers become `donna:`**: `<!-- donna:task 42 -->`, `donna:question`, `donna:reply`. The parsing for them moves out of `App\Integrations\GitHub\Orc` into a class of its own. `Orc` keeps what reads Orc's own PRs (the decisions table) and `wrote()`, which both use.
- **Doc comments, the route file's comments and error messages** stop naming `/orc:task-*`.

### Setup

- **`donna-runs` environment:** the setup script installs `donna-run@donna` from `joshevensen/donna` instead of `orc@hexbyte` and `util@hexbyte`. Its first line names the `donna-run` version, so a release rebuilds the cached environment. `github.com` is already allowed.
- **The scheduled task's prompt** runs `/donna-run:build`.
- **The scheduled task's repositories** must include every repository Donna builds in, `joshevensen/donna` included. The failed run had only `fibermade` *(Josh's setting, not a code change; [code-runs.md](../instructions/code-runs.md) step 4.4)*.
- **Josh's `orc` environment and his Mac** add the `donna` marketplace and install `donna@donna`. Orc stays.
- **Tokens don't change.** The existing `orc-runs`, `cloud-orc` and `mac-orc` tokens keep working: the ability is the same, only the path moved.

### Orc clean-up

Once this phase is built and a real run has gone through, an issue in `joshevensen/hexbyte` removes `task-build`, `task-mockup`, `task-update` and `scripts/donna` from Orc, and the parts of `build.md` that only they used. That's Orc 3.0.0, since skills go away. Filed after the first real run, so Orc's copies stay as a reference until the fork is proved.

### Docs this changes

1. **`vision.md` → Code Work:** Donna runs Claude Code with her own `donna-run` plugin from this repository, not Orc; mockups are `/donna:mockup` and `/donna:update`; Josh's own Orc skills stay for work outside Donna.
2. **`phases.md`:** a Phase 6.1 entry under Phase 6, and the Phase 6 bullets that name `/orc:task-*`.
3. **`domain.md`:** the invariant about "an account Orc posts from" names the marker's new prefix; the `/api/v1/orc` invariant names `/api/v1/plugins`.
4. **`CLAUDE.md`:** the Layout gains `plugins/` and `.claude-plugin/`; the stack table's Code worker row names `/donna-run:build`.
5. **`phase-6.md`:** a line under Status pointing here; the skill names and paths stay as history.
6. **`docs/instructions/code-runs.md`:** the false "checked against what shipped" line; the scheduled task's prompt; `/donna:mockup` and `/donna:update` on the Mac (marketplace and install commands); every `/orc:task-*` and `/api/v1/orc`.
7. **`docs/instructions/claude-code-environment.md`:** the `donna-runs` setup script and its version line; adding `donna@donna` to the `orc` environment; "Keeping Orc current" becomes "Keeping the plugins current"; the troubleshooting rows.
8. **`docs/instructions/verify-setup.md`:** the code-task checks name the new skills.

### Testing

Feature tests, same rules as Phase 6:

- **The contract.** For each command (`next`, `get`, `get --run`, `claim`, `pull-request`, `blocked`, `ready`, `files-post` for a mockup and for results), run the real script with `DONNA_DRY_RUN=1` and send the request it printed through Donna's route. Each is accepted. This is the test that would have caught this failure.
- **The two copies of the script are identical.**
- **`claim` without `session_url`** is accepted and stores none.
- **The hold check:** `get` with a `run_id` that no longer holds the task answers `409`; with the holding run, or with none, `200`.
- **Markers:** the Phase 6 webhook tests, with `donna:` markers. A PR carrying the old `orc:task` marker isn't linked.
- Existing Phase 6 tests move to the new prefix; none is added for the rename itself.

The skills themselves can't run in CI. What only a real run shows (the session URL pattern, the plugin loading in a scheduled task, a run reaching `review`) goes in the PR for Josh to check, and the first real run is Phase 6's [First real test](phase-6.md#first-real-test).

### Open questions

None.
