# Lists beside the chat (Code Task 38)

Donna's projects, tasks, drafts and files stop being answers that scroll away in the chat and become read-only lists that are always at hand: a column beside the chat on wide screens, tabs on a phone. A slim header carries the icon and what she has cost. This is a change between phases, not a phase: it was specced with Donna as Code Task 38 and built by that task's run. Look and components are in [`design.md`](../design.md); the vision's UI section is [`vision.md`](../vision.md#ui); the commands it retires came from [Phase 4](phase-4.md) and [Phase 6](phase-6.md).

**Status:** specced with Donna on Code Task 38, with Josh's decisions of 2026-12-06 and 2026-12-08 (below), and built by that task's run. The mockups are in Donna on the task, not in this repository (see [Mockups](#mockups)).

**Why.** `/projects`, `/repos`, `/tasks`, `/drafts` and `/files` answer inside the chat and scroll away, and the answers are gone on reload. Josh wants those lists always there. The cost line under the input moves to a header, with a projection for the month added.

**Vision check.** The vision said "Chat is the interface". It now says chat is the main interface, with read-only lists beside it or in tabs; that change was made first, before any UI work. The lists don't add a way to change anything: every change still happens by talking to Donna.

---

## User Stories

1. On my phone the app opens on Chat, with a tab bar at the bottom: Chat, Projects, Tasks, Drafts, Files. A tab shows that list; Chat shows the conversation and the input. A reload always brings me back to Chat.
2. On my Mac or iPad the lists sit in a column on the left, with the chat on the right. The input is always there.
3. The header shows Donna's icon and three figures: today, month to date, and what the month will come to at this rate. `/cost` still gives me the breakdown.
4. Projects shows each project as a card under Active, Parked and Proposed: its name, a sentence or two about it, its repos, and how many tasks and drafts it has.
5. Tasks shows what's in flight by repo and status, with a link to the PR. Drafts shows drafts and ideas by repo. Tapping a task shows its spec, read-only.
6. Files shows kept files first, then recent ones, and opens them in the viewer as today.
7. Opening anything (a file, repo, issue, pull request, doc or task) never takes space from the chat on a wide screen. On the phone it's a full-screen sheet.
8. On a wide screen the page scrolls my messages, the input stays put, and the last message is never hidden behind it.

**Settled with Josh (2026-12-06 and 2026-12-08)**

- Repos have no list of their own. They are plain labels on their project's card, and every repo belongs to a project, so there's no "Not in a project" group. A repo label doesn't open anything.
- The viewer keeps Back and Close as today. The file viewer keeps its keep switch and its wording, and markdown keeps Edit as it is. Only the file viewer has a switch.
- There are no phone mockups for Projects and Tasks: the wide cards and rows are used at full width.
- Task rows open a read-only task view: title, "Task N · repo · status · Read-only", the PR link, the spec.
- The header icon is rounded 22% as on the sign-in screen; the figures are separated by a Shirt 35% `|`; an empty month shows $0.00 three times.
- Empty lists keep the old command wording: "No projects yet.", "Nothing in flight.", "No drafts or ideas.", "No files yet."
- On a wide screen the viewer covers the tabs and the list, not the header.

### Not in this change

- **Any write from a list.** No buttons, no drag, no status changes. Ask Donna.
- **Detail views for projects or repos.** A project card does nothing when tapped.
- **Badges or counts on the tabs.** Design's "doesn't beg for attention" holds.
- **Anything outside the repo.** No new key, account or setting, so no file in `docs/instructions/`.

---

## Design

### What's decided and why

- **The lists are the old commands' data, shown somewhere that stays.** They read the same endpoints `/projects`, `/tasks`, `/drafts` and `/files` read, plus three read-only fields (below). No new write path.
- **The five commands go.** A list beside the chat replaces them, and two ways to see the same thing would drift. `/cost`, `/decline`, `/doc`, `/eval`, `/people` and `/settings` stay. A removed command typed by hand is an ordinary message to Donna.
- **The projection is code.** Month to date ÷ days elapsed (today counts, so day 1 divides by 1) × days in the month, in Josh's timezone with the same midnight as today's figure, in integer cents rounded half up. No model call. Early in a month it swings widely; that's expected and left as it is.
- **The tab is never remembered.** Chat is where Josh starts, so a reload opens on Chat.

### Layouts

| Width | Layout |
|---|---|
| Under 768px | Header on top, tab bar at the bottom, and between them the chat or one list. The input shows on Chat only. Anything opened is a full-screen sheet over everything, the tab bar included. |
| 768px to 1199px | Two equal columns. Left: header, tabs (Projects, Tasks, Drafts, Files), the list. Right: the chat, with no header of its own. |
| 1200px and up | The chat is 700px wide; the lists column takes the rest, with no maximum. |

On wide screens anything opened shows inside the lists column under the header, covering the tabs and the list until it's closed. The chat never gives up space.

### Header

48px, Raised. The icon at the left, drawn from `public/icon.svg`, 28px, corners rounded 22%. At the right `$today | $month-to-date | $projected` in Shirt 65% with tabular numerals and Shirt 35% separators. Not a button. A screen reader reads "Spent today $X, month to date $Y, projected for the month $Z". The figures come from the messages poll (`meta.costs`), so they stay current without another request.

### Tab bar

Phone only. Five equal tabs, an icon over a label, on Panel with an Inset hairline above and room for the home indicator. Selected is Shirt and heavier, the others Shirt 65%. No Accent, no badges.

### The lists

- **Projects** — cards grouped Active, Parked, Proposed (empty groups left out). Name, summary, repos as monospace labels, counts ("3 tasks · 1 draft", "No tasks · no drafts"). Tasks counts ready, building, blocked, review and revise; drafts counts draft and idea.
- **Tasks** — grouped by repo, then status in the order review, blocked, building, ready, as `/tasks` was. A row is the number and title, and a `PR #N` link to GitHub when there is one. The row opens the task view.
- **Drafts** — drafts and ideas grouped by repo, as `/drafts` was. A row opens the task view.
- **Files** — "Kept", then "Recent, not kept", as file cards. A card opens the file viewer: images with the image note and Open original, CSV and text as Read-only, markdown with Edit as today.

Each list is fetched when its tab is shown, every time.

### Task view

The viewer, read-only: the title, then "Task 37 · donna · Building · Read-only", a `PR #51` link when there is one, then the spec as rendered markdown. Back and Close, nothing else.

### Scrolling

- **Two columns:** the page scrolls the messages. The input is pinned to the bottom of the chat column with padding under the last message. The lists column is fixed and scrolls inside itself. A new message scrolls to the bottom only if the page was already there.
- **Phone:** the chat keeps its own scrolling thread. The header and the tab bar never scroll.

### API

All read-only additions; nothing is removed (the repositories index stays).

| Endpoint | Adds |
|---|---|
| `GET /api/v1/costs` | `data.projected_usd` (string, two decimals, `"0.00"` for an empty month), from `App\Costs\CostReport::projectedUsd()` |
| `GET /api/v1/messages` | `meta.costs` becomes `{today, cycle, projected}`; the header reads it |
| `GET /api/v1/projects` | per project, `summary` (string or null), `task_count` and `draft_count`, counted by query through a new `Project::codeTasks()` |
| `GET /api/v1/code-tasks/{id}` | `spec` (string or null): the markdown of the task's spec file. The index doesn't carry it |

### Removed

`/projects`, `/repos`, `/tasks`, `/drafts` and `/files`: the commands, their picker entries and their chat answers (the project lines, repo cards and task rows in the timeline). The cost line under the input. The lookup cards `/doc` shows for several matches stay.

### Mockups

In Donna, on Code Task 38: the page `lists.html` (file #33) and eight screenshots sent 2026-12-08, of the default, empty, file-open and task-open states, each at 1280 and 390 wide. There are none for the Drafts or Files lists at either width, or for Projects on a phone; those use the Tasks and Projects rows and cards. The build treats the mockups as the target.

### Docs this changes

- **`vision.md`:** the UI section (chat is the main interface, with read-only lists beside it or in tabs; the header; where the viewer opens) and "Visible to Josh" under Running Costs.
- **`design.md`:** the header replaces "No header"; new tab bar, lists column, lists, project card and task view entries; the viewer's placement; the command picker's list and command answers; project lines and repo cards removed (lookup cards stay); the cost line gone from the input; Platform layout.

### Testing

- **Pest:** the projected figure through `GET /api/v1/costs`, in a dataset of mid-month, the first day of a month and February; `meta.costs.projected` on messages; projects carry summary and counts; a code task's show carries its spec.
- **Vitest:** cost figures and the spoken label, project counts and grouping, the removed commands being ordinary messages, the lists, the tab bar, the header and the task view.
- **Playwright:** one flow for the phone and one for the two columns, with the API faked.
- Tests that only covered the five removed commands or the old split layout are deleted and listed in the PR; any that also covered something that stays is changed instead.

### Needs a real device

Both layouts on an iPhone, an iPad in portrait and landscape, and a MacBook; the pinned input and the padding under the last message on two columns; the header early in a month.
