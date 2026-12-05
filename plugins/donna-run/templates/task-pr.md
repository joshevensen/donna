# Task PR description

What `/donna-run:build` writes on a Code Task's PR. It writes it twice:
a short body when it opens the draft, then the review format once CI is
green, rewritten again after each revision. Josh reads it in about two
minutes. The spec stays in Donna, and the result screenshots go there too,
so the body carries neither.

## Draft (step 4)

```markdown
<!-- donna:task {id} -->
🚧 Building task {id}. This description is replaced when the PR is ready for review.

<details><summary>Decision record — {n} decisions</summary>

| # | Where | Decision | Options | Chose | Confidence | Why |
|---|---|---|---|---|---|---|

</details>
```

The decision record is the durable copy of the run's decisions: the run
rewrites this body whenever it gains rows, and restores from it after a lost
session.

## Review format (step 8)

Fill the repo's own PR template where it has one
(`.github/PULL_REQUEST_TEMPLATE.md`, or a `pull_request_template.md` in the
root, `docs/` or `.github/`), or else the headings of
`${CLAUDE_PLUGIN_ROOT}/templates/pull-request-template.md`: keep its headings
in their order, without a `Closes` line (there's no issue). Then add the sections below that it doesn't
already cover. Leave out any section with nothing to say, except **Acceptance
criteria**, **Deviations from the spec** and **Risk**, which are always there.

```markdown
<!-- donna:task {id} -->
**{one line: what changed, from the user's side}**

{the repo template's headings, filled: what changed and why in two or three
lines; breaking changes; how it was tested — the verification commands that
ran and their result}

## Acceptance criteria
| AC | Proved by |
|---|---|
| AC-1 | `{test file}::{test name}` |
| AC-2 | `{command}` — {what it shows} |
| AC-3 | needs human check — {why a test can't cover it} |

## Deviations from the spec
{none | - {what differs} — {why}}

## Risk
**{normal | money | auth}** · checked as **{Light | Standard | Heavy}**: {verification commands + CI | + independent review, {f} finding(s) fixed, {r} refuted | + four-way review, deploy scan, {mutation or coverage result}}
**Read closely:** `{path}` — {why} *(money or auth only: every file on the money or auth path)*

## Needs human check
- {each item from the spec's Needs human check section, and each AC above marked that way}

## Choices worth knowing
- {decision} → {choice} — {why} *(low confidence)*
- {a non-obvious high-confidence choice, only if a reader would trip on it}
{k} more in the decision record below.

## Where to look
**Scrutinize:** `{path}` — {why: subtle logic, a risky edge, a check that couldn't run here}
**Skim:** `{path}` — {why: generated, lockfile, mechanical rename, fixture data}

## 🚀 Before you deploy
1. {step, with the exact command} — {why, one clause}

## Screenshots
Mockup and result screenshots for each state are in Donna, on task {id}.

<details><summary>Decision record — {n} decisions</summary>

| # | Where | Decision | Options | Chose | Confidence | Why |
|---|---|---|---|---|---|---|

</details>
```

- **Title**: `Task {id}: {task title}`. Never change it.
- **Line 1** is always the marker. Donna links the PR to the task from it.
- **Acceptance criteria**: one row per AC ID in the spec, in order. A row
  names the test or command that proves it, or says `needs human check` and
  why. A row can't be left empty.
- **Deviations**: anything built differently from the spec, including a
  decision the spec's table made that the build couldn't keep. A deviation
  from agreed behavior would have blocked the run instead, so what's here is
  small and has a reason.
- **Risk**: the task's risk flag and the tier its checks ran at. For `money`
  or `auth`, list every changed file on that path under Read closely.
- **Choices worth knowing**: every low-confidence decision and at most three
  others, with reasons taken from the decision record. Never invent one.
- **Where to look**: never list a file that holds logic under Skim. Anything
  that could not be checked here (`not checked here: {what} — {why}`) goes
  under Scrutinize.
- **Screenshots**: only for a `ui` task. No images in the PR.
- No spec snapshot: the spec is in Donna.

Rewrite the body with `gh-rest pr-edit {pr} --body-file …` whenever the work
changes what it says.
