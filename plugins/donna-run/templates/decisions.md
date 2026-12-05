# Decisions, rules and learning

A build run decides nearly everything itself. This is how it records what it
decided, applies the rules a repo already has, and turns a choice that keeps
recurring into a new rule.

The rules live in the repo, in `.orc/decisions/`: Josh's own Orc sessions
write them too, so a repo has one set of rules whoever builds in it.

## What counts as a decision

A choice between real alternatives that someone couldn't see from the diff:
which pattern or library, where something lives, how errors are handled, how
a test is shaped, how a review finding or PR comment was settled, a departure
from the spec as written.

**Not** decisions: anything obvious, and anything forced by the spec, the
codebase, `CLAUDE.md` or a rule in `.orc/decisions/resolved.md`. An empty
table is right for a mechanical change.

## Before deciding: apply the rules

Read `.orc/decisions/resolved.md` once at the start of a run (a missing file
is an empty one). Before choosing between alternatives, look for a rule whose
situation matches and whose *applies when* holds:

- **Clear match** — follow it. That is not a decision and is not recorded.
- **No clear match** — decide, and record it.

`CLAUDE.md` outranks `resolved.md`. Neither overrides behavior Josh agreed to
in the spec; a real conflict between a `CLAUDE.md` rule and the agreed
behavior that following the rule can't resolve is a block.

## The record

The spec's own Decisions table holds the choices Josh and Donna made while
writing it; it is binding and never edited here. The run's choices go in a
second table, the decision record: the working copy is
`.donna/tmp/task-{id}-decisions.md`, and the durable copy is the collapsed
`<details>` section of the PR body (`${CLAUDE_PLUGIN_ROOT}/templates/task-pr.md`).
Rewrite the PR body whenever the record gains rows. If the working copy is
gone, restore it from the PR body first, so no row is dropped.

```markdown
| # | Where | Decision | Options | Chose | Confidence | Why |
|---|---|---|---|---|---|---|
| 1 | `app/Jobs/Import.php:40` | Where the retry lives | job · caller | job | high | every other job retries itself (`app/Jobs/Sync.php:22`) |
| 2 | `resources/js/pages/Setup.tsx` | Empty-state copy | spec wording · shorter | shorter | low | spec wording wrapped on mobile; would keep it if it must match the email |
| 3 | review | N+1 in the export query (review-impact) | eager load · leave | eager load | high | confirmed by finding-verifier; fixed in `app/Exports/Orders.php:31` |
```

- **Where** — `path:line`, or `review`, `PR comment`, `CI`, `spec`.
- **Confidence**
  - **high** — evidence settles it: a file, an existing pattern, a rule, a
    test, a hard constraint. The Why cites it.
  - **low** — a reasonable senior could choose the other way, or it rests on
    an assumption. The Why says what would change the choice.
  - Never mark a row high to make it look settled. A departure from the spec
    as written is always low.
- Escape a literal `|` inside a cell as `\|`.

Nothing here is asked about. Low-confidence rows are where Josh's attention
goes afterwards: each one is listed in the PR description.

## History and rules: `.orc/decisions/`

Two files in the repo, committed with the work that changes them. Create
either one when it is first written to.

- `.orc/decisions/made.md` — the history: what was chosen, per situation.
  Never read to make a choice.
- `.orc/decisions/resolved.md` — the rules. Read at the start of every run.

`made.md` — one section per situation, one line per piece of work it came
up in. A run names its work `task {id}`; Orc's sessions name theirs by issue
number (`#{issue}`):

```markdown
## {situation — one specific line, so unrelated decisions don't merge}
- {choice} — task {id} — {why}
```

`resolved.md` — one section per rule:

```markdown
## {situation}
- applies when: {area, paths, or conditions}
- choose: {the choice}
- why: {the reason}
- from: task {id}, #{issue}, task {id}
```

## Learning

After the task's checks are done and before its PR is marked ready, go
through the decision record. Take only the choices that **could come up again
in other work** — how this codebase does a *kind* of thing. Skip anything
about this feature's own behavior, copy or data, and skip departures from the
spec.

For each one (situation S, choice C, why W, this work n = `task {id}`), match
S against the section headings by meaning, not wording:

1. **A rule in `resolved.md` covers S** — nothing to record. (If C differs
   because the rule's *applies when* didn't hold, the row's Why already says
   so.)
2. **A section in `made.md` matches S**
   - Add `- C — n — W`, unless n is already listed.
   - The section has a `- promoted:` line → stop there. It was already made a
     rule once; if that rule is no longer in `resolved.md` Josh
     vetoed it, so never promote it again.
   - Lines in the section disagree (different choices) → never promote. Note
     it once for the PR description: `no rule yet: {S} — chosen both ways
     (a, b)`.
   - Otherwise, when **three different pieces of work** chose C → **promote**: add
     the rule to `resolved.md` with `from:` listing the three, add
     `- promoted: a, b, c` to the section in `made.md`, and note
     `📌 {S} → {C}` for the PR description.
3. **No match** — add a new section to `made.md`.

Commit both files on the task's branch (`docs(task {id}): record decisions`).
Promotion never asks. Josh vetoes a rule by deleting it from `resolved.md`; it
stays deleted.
