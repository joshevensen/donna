---
name: mockup
description: Make or continue the mockup for one of Donna's Code Tasks — read the task from Donna's API, build one interactive mockup page per screen from the spec and the real code (or pick up the pages Donna already holds), and tune them in chat until they look right. No branch, no commit. Send the result back with /donna:update. Invoke as /donna:mockup {task id}.
model: opus
---

## User Input

```text
$ARGUMENTS
```

Follow `${CLAUDE_PLUGIN_ROOT}/templates/working-style.md` for how you behave
and how you word what you say.

`mockup` makes the mockup for one of Donna's Code Tasks, here where the code
is, so it uses the app's real theme and components. Donna owns the spec;
this skill only reads it. The mockup lives in Donna until the build: nothing
is committed, no branch is made, and GitHub is not touched.

`{donna}` below stands for `${CLAUDE_PLUGIN_ROOT}/scripts/donna`. It reads
Donna's base URL from `DONNA_URL`. In a cloud session the token is a network
secret for Donna's host. On your own machine it is `DONNA_TOKEN`.

Donna answers with the task under `data`: `.data.spec`, `.data.files`,
`.data.repository.full_name` and so on (the shapes are in the script's
header).

## Steps

### 1. The task

`$ARGUMENTS` must be a task number. If it isn't, say
`Usage: /donna:mockup {task id}` and stop.

```bash
mkdir -p .donna/tmp/task-{id}/mockups
git check-ignore -q .donna/tmp/x || echo ".donna/tmp/" >> "$(git rev-parse --git-path info/exclude)"
{donna} get {id} > .donna/tmp/task-{id}/task.json
```

The second line keeps the scratch files out of commits. It goes in the
clone's local exclude file, so it changes nothing that is tracked.

- If the last call exits non-zero, say what it printed in one line
  (`DONNA_URL` unset, task not found, Donna unreachable) and stop.
- The task's `.data.repository.full_name` (`owner/name`) must be the repo you
  are in: compare it with the `owner/name` at the end of
  `git remote get-url origin`, without `.git` and ignoring letter case.
  Cloud sessions use a proxy URL, so compare only that part. If it isn't,
  say which repo the task belongs to and stop.
- Read the spec (`.data.spec`). It names the screens, and the states each
  one needs. If it names no screens, say so and stop: Josh settles the
  screens with Donna first.

### 2. Start from Donna's copy when there is one

If `.data.files` lists any entry with `kind` `mockup`, download each page
before writing anything:

```bash
mkdir -p .donna/tmp/task-{id}/donna
{donna} file-get {id} {file id} .donna/tmp/task-{id}/donna/{name}
```

`{name}` is used only when it is a plain file name (letters, digits, `.`,
`_`, `-`, ending `.html`, not only dots). For any other name, say so and
stop.

Donna's pages are the starting point. Continue from them and don't rewrite
them from scratch.

- **A page that isn't in `mockups/` yet**: copy Donna's copy in.
- **A page also in `.donna/tmp/task-{id}/mockups/`** (tuning from an earlier
  session on this disk): compare the two (`cmp`). Where they differ, the
  local page may hold tuning that was never sent. Ask once with
  `AskUserQuestion`. **Keep the local pages (Recommended)**: they are newer
  unless someone sent from another machine. **Use Donna's copy**: local
  changes that were never sent are lost. Keep `note.md` either way.
- If a download fails, say which page and stop. Starting over silently would
  lose earlier tuning.

### 3. Write the missing pages

For each screen the spec names that has no page yet, write
`.donna/tmp/task-{id}/mockups/{page}.html` from
`${CLAUDE_PLUGIN_ROOT}/templates/mockup.html`. Follow the rules in its
header: the app's real theme tokens and component markup, realistic content,
every new control working, every state the spec names reachable from the
State bar, changed regions marked. Read the real page and its components
first. The mockup shows the page after the change, not a redesign. Set each
page's `STATES` list to the states the spec names for that screen. Each one
is a lowercase slug of the spec's words (`Validation error` →
`validation-error`), unique on the page. Use the same slug in `data-state`.
The template matches `data-state` as space-separated tokens, so a name with a
space would never show.

### 4. Tune it with Josh

1. **Show** each page in the chat. Publish it as a private Artifact when the
   Artifact tool is available. Otherwise send the file for inline rendering
   (`SendUserFile` with `display: "render"`). Otherwise give its path.
2. **Ask** per page with `AskUserQuestion`, up to four pages per call:
   **Looks right** or **Change it**, where the free-text answer says what to
   change. For a change, edit the same file, publish it again to the same
   Artifact, and ask about that page again.
3. Keep a running list in `.donna/tmp/task-{id}/note.md` of anything decided
   while tuning that the spec doesn't say: a state added or dropped, copy
   changed, a control moved, an edge case settled. One line each.
   `/donna:update` sends it.

Keep going until every page is **Looks right**. Nobody else approves these.
If nobody is there to answer, stop where things stand and say so.

### 5. Hand off

One short message:

```
✅ Task {id} — {k} page(s) approved: {page}, {page}
📋 Decided while tuning: {one line each from note.md | nothing new}
➡️ Send them to Donna: /donna:update {id}
```

The files are in `.donna/tmp/task-{id}/` and aren't committed. This disk is
temporary in a cloud session, so send them before it ends.
