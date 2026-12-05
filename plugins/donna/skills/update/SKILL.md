---
name: update
description: Send a Code Task's mockup back to Donna — each page's HTML, a screenshot of every state at desktop and phone width, and a short note of what was decided while tuning that the spec doesn't say yet. Refused by Donna once the task is ready, and then nothing changes. Run after /donna:mockup. Invoke as /donna:update {task id}.
model: sonnet
---

## User Input

```text
$ARGUMENTS
```

Follow `${CLAUDE_PLUGIN_ROOT}/templates/working-style.md` for how you behave
and how you word what you say.

`update` sends the mockup that `/donna:mockup` made for one of Donna's Code
Tasks back to Donna, where Josh finishes the spec. It commits nothing and
touches no branch or anything on GitHub.

`{donna}` below stands for `${CLAUDE_PLUGIN_ROOT}/scripts/donna` (see its
header for `DONNA_URL` and the token).

## Steps

### 1. What there is to send

`$ARGUMENTS` must be a task number. If it isn't, say
`Usage: /donna:update {task id}` and stop.

The pages are `.donna/tmp/task-{id}/mockups/*.html`. If there are none, say
`No mockup for task {id} here — run /donna:mockup {id} first.` and stop.

```bash
git check-ignore -q .donna/tmp/x || echo ".donna/tmp/" >> "$(git rev-parse --git-path info/exclude)"
```

This keeps the scratch files out of commits, using only the clone's local
exclude file.

### 2. Screenshot every state

Each page's states are its `STATES` list. For every page, every state, and
both widths (1280 and 390), take a screenshot with the preinstalled
Playwright `chromium`:

- use a 1400 × 900 viewport, so the 1280 frame fits at its full width;
- open the page file;
- click the width button (`[data-w="1280"]` or `[data-w="390"]`) and the
  state's button in `#states`;
- wait for the `#view` iframe to load. Then set its `max-width` to `none` and
  its height to its document's `scrollHeight`, so nothing is cut off;
- screenshot the iframe element to
  `.donna/tmp/task-{id}/screenshots/{page}--{state}--{width}.png`. `{page}`
  and `{state}` are lowercase slugs (runs of anything but letters and digits
  become one `-`), so the `--` separators can't occur inside one and no two
  page/state pairs share a file name. If two states on one page slug to the
  same name, say so and stop.

Before sending, check that the number of screenshots is pages × their
states × 2. A mismatch means one was overwritten or missed: say which and
stop.

Write the script to `.donna/tmp/task-{id}/shoot.js` and run it with `node`.
Delete stale screenshots first, so only this run's are sent. If a page has a
state with no button, or a screenshot fails, say which page and state and
stop. Send nothing rather than an incomplete set.

### 3. The note

`.donna/tmp/task-{id}/note.md` holds what was decided while tuning that the
spec doesn't say yet (a state added, copy changed). Read the spec
(`{donna} get {id}`, `.data.spec`; if it exits non-zero, say what it printed
and stop) and the pages. Make sure every such decision is in the note, one
line each. Drop anything the spec already says. If nothing is new, the note
says `Nothing new — the mockup follows the spec as written.`

### 4. Send

```bash
{donna} files-post {id} \
  --page .donna/tmp/task-{id}/mockups/{page}.html ...          # every page
  --screenshot .donna/tmp/task-{id}/screenshots/{file}.png ... # every screenshot
  --note .donna/tmp/task-{id}/note.md
```

One call with everything, so Donna replaces the earlier set as a whole. She
takes at most 30 files in one call: more than that, say how many there are
and stop, sending nothing.

- **Exit 0**: report:
  ```
  ✅ Task {id} — sent {p} page(s) ({page}, {page}), {s} screenshot(s) and the note
  📋 {each note line | Nothing new}
  ➡️ Finish the spec with Donna.
  ```
- **Exit 4** (the task is past `draft`: its spec is locked): say
  `🔴 Donna refused: {her message}` and that nothing was sent or changed.
  Josh drafts it again with Donna first. Stop.
- **Exit 5** (a file Donna can't take, or a token she doesn't accept for
  tasks): say `🔴 Donna refused: {her message}` and that nothing was stored.
  Stop.
- **Any other exit**: say what the helper printed, in one line. If the request
  never reached Donna (`DONNA_URL` unset, a bad argument, a missing file),
  say nothing was sent. Otherwise (a timeout, a dropped connection, a 5xx)
  say it's **unknown** whether Donna stored the set. Sending again replaces
  the whole set, so running the same command again is safe either way. The
  files stay in `.donna/tmp/task-{id}/`.
