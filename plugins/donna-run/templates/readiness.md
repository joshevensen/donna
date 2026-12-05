# Readiness

What a build run needs from a repo, and what it does when the repo doesn't
have it. A run never sets a repo up: anything it would add that the spec
didn't ask for is out of scope, so it works around the gap and says so in
the PR.

## Verification commands

The repo's `CLAUDE.md` is the contract for how work is verified:

- **`## Verification`** — the full test, lint and build commands. CI's job,
  and the fallback to scope down from.
- **`## Focused Verification`** — the command shape for running only the
  tests around what changed (a PHPUnit `--filter`, `pytest -k {expr}`, a test
  path argument). This is what the run uses while building.
- **`## CI-Only Verification`** (optional) — suites the run never runs, in
  any form: browser, end-to-end, anything slow. CI is the only place they
  run.
- **`## Mutation Testing`** (optional) — a mutation command, used on Heavy
  changes.

If `CLAUDE.md` has neither `## Verification` nor `## Focused Verification`:

1. Find the real commands: `package.json` and `composer.json` scripts,
   `Makefile` targets, `artisan`, `pyproject.toml`, the CI workflow files.
   Ignore `dev`, `watch`, `start` and `preview`.
2. Use them, with the filtered form of the test command for focused runs.
   Heavy suites (`playwright.config.*`, `cypress.config.*`, scripts named
   `e2e`, `playwright`, `cypress` or `browser`) are left to CI.
3. Don't write them into `CLAUDE.md`. Say in the PR body, under Where to
   look, which commands you used and where you found them.
4. If the repo has no test, lint or build command at all, say so there too:
   the change is checked by reading the diff and by CI, if any.

## PR template

The review body fills the repo's own PR template when it has one
(`.github/PULL_REQUEST_TEMPLATE.md`, or a `pull_request_template.md` in the
root, `docs/` or `.github/`). When it has none, use the headings of
`${CLAUDE_PLUGIN_ROOT}/templates/pull-request-template.md` in the body.
Never add a template file to the repo.

## Scratch directory

Scratch files go in `.donna/tmp/`, which the run makes git ignore through
the clone's local exclude file, changing nothing that is tracked:

```bash
git check-ignore -q .donna/tmp/x || echo ".donna/tmp/" >> "$(git rev-parse --git-path info/exclude)"
```
