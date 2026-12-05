# Changelog

Donna's two Claude Code plugins, in the `donna` marketplace at the root of
this repository (`.claude-plugin/marketplace.json`). Each has its own version
in its `.claude-plugin/plugin.json`; a release of either bumps it here and
there, and the `donna-runs` environment's setup script names the `donna-run`
version so the cached environment is rebuilt.

## donna-run 1.0.0 — 2026-12-05

- `/donna-run:build`: build one ready Code Task unattended, as a cloud
  scheduled task Donna fires. Forked from Orc 2.2.0's `/orc:task-build` and
  rewritten against Donna's API as built (`/api/v1/plugins`): the claim sends
  the session's ID and URL, the run ID travels in the body, and the hold
  check before every push gets `409` once the run no longer holds the task.
- Markers are `donna:task`, `donna:question` and `donna:reply`; branches are
  `donna/task-{id}-…`; scratch is `.donna/tmp/`.
- Its own copy of the build steps (one task, one PR, no merge), the
  templates and the review agents. `gh-rest` has no merge, close or issue
  command.

## donna 1.0.0 — 2026-12-05

- `/donna:mockup` and `/donna:update`: make a Code Task's mockup where the
  code is, tune it with Josh, and send it to Donna. Forked from Orc 2.2.0's
  `/orc:task-mockup` and `/orc:task-update`, unchanged in what they do,
  rewritten against Donna's API as built.
