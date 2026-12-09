# Design

How Donna looks and feels. [`vision.md`](vision.md) (UI section) says what the interface is — chat, dark mode only; this doc says what it's made of. Code Task specs and their mockups reference this for color, type, and components rather than redefining them.

Status: color, icon, and principles are settled (the palette is an indigo ramp from one purple scale). The web app's components are built — the chat, its input, errors and sign-in; attachments, file cards and the file viewer; the repo, issue, pull request and doc views; the approval card; the header, the lists beside the chat, the tab bar, project cards and the task view — and the web app's stylesheet, `resources/css/app.css`, is where their exact sizes live. The components nothing has built yet (quick capture, the native apps) are still first drafts.

---

## Principles

- **Dark only** — one theme, no toggle, no light variant. The web app and the native apps all declare dark.
- **Chat is the interface** — the design is a quiet frame around a conversation. The lists beside it are for looking, not doing: read-only, and never louder than the chat. Chrome is minimal; color is used for meaning, not decoration.
- **Indigo dark, one purple voice** — surfaces are a ramp of near-blacks tinted indigo. Purple is the brand: Donna's bubbles are a deep plum, and the brighter Accent is the single interactive color (send, the selected marker). Josh's bubbles are a muted gray-violet, so in a conversation the plum is her.
- **Doesn't beg for attention** — no badges that count up, no streaks, no decorative motion. Donna is measured by how much she helps, not how much she's used (see vision, Presence).
- **Tailored, not flashy** — the icon is a tailored suit jacket; the app should feel the same: deep, restrained, well-fitted.
- **Web first, native later** — the web app is the first front end (see vision, UI). It uses plain HTML and CSS with system fonts and the tokens below. When the native apps arrive they use SwiftUI system components, Dynamic Type and platform conventions, with the same tokens.

---

## Color

Every purple comes from one scale: `#10002B` `#240046` `#3C096C` `#5A189A` `#7B2CBF` `#9D4EDD` `#C77DFF` `#E0AAFF` ([coolors](https://coolors.co/palette/10002b-240046-3c096c-5a189a-7b2cbf-9d4edd-c77dff-e0aaff)). The surfaces are near-blacks tinted toward it; the lightest three shades are unused (Shirt text fails on them).

### Ink — surfaces

Near-blacks tinted indigo, darker than anything in the scale so Donna's bubbles can stay deep and still come forward. Numbers run dark to light; surfaces get lighter as they come forward.

| # | Name | Hex | Role |
|---|---|---|---|
| 1 | Canvas | `#07001A` | Page and window background — what everything sits on |
| 2 | Inset | `#0E0326` | Hairlines and separators on Canvas; recessed fills (code blocks, table stripes, error banner) |
| 3 | Panel | `#0B0221` | The lists column, the tab bar, the viewer, the input bar |
| 4 | Raised | `#1A0B38` | The header, cards and list rows, the input field, items in a sheet |
| 5 | Hover | `#26144A` | Hover and pressed backgrounds, the selected row, borders on Raised |

### Purple — the brand

| Name | Hex | Role |
|---|---|---|
| Plum | `#3C096C` | Donna's chat bubbles and her typing dots: a deep surface with Shirt (warm cream) text. Also the icon's jacket. |
| Plum Deep | `#10002B` | Code blocks inside Donna's bubbles. |
| Accent | `#7B2CBF` | The icon's background and lapels, and the single interactive color: the send button, the selected-item marker, the Active dot, the keep switch, and the repo tags on project cards (links to GitHub, `#8B3FD0` on hover). Never a page or panel background. |

### Josh's bubbles

| Name | Hex | Role |
|---|---|---|
| Charcoal | `#211C30` | Josh's chat bubbles only. A muted gray-violet, so Plum is the only real color in a conversation. |

### Eval

| Name | Hex | Role |
|---|---|---|
| Eval Line | `#C77DFF` | A 1.5px line just inside the edge of every bubble said in eval mode, Josh's and Donna's, and of an eval run's report. A lighter shade from the scale, used only as a line, never a fill (Shirt text fails on it). Drawn inside the edge, so a bubble doesn't move when it has one. |

### Error

| Name | Hex | Role |
|---|---|---|
| Error | `#E05A55` | Error borders and icons only, always with a message. The one non-brand hue; purple can't mean "something went wrong". |

### Neutrals — text

Shirt is the icon's blouse; Tie keeps its name from the old icon's knot. Shirt stays a warm cream against the cool indigo.

| Name | Hex | Role |
|---|---|---|
| Shirt | `#F4EBE1` | Primary text and icons, on every surface including both kinds of bubble; primary buttons (with Tie text) |
| Tie | `#10002B` | Text on Shirt-colored fills |

Secondary text is Shirt at 65% opacity; disabled is 35%. Don't introduce a pure white or pure black.

### Layering

Canvas (1) → Inset (2) → Panel (3) → Raised (4) → Hover (5). Accent, Plum and Charcoal are not steps in the ramp: Plum and Charcoal are the two kinds of bubble, Accent is the things you press.

### Contrast

Measured (WCAG):

| On | Shirt | Shirt 65% | Shirt 35% | Accent | Error |
|---|---|---|---|---|---|
| Canvas `#07001A` | 17.4 : 1 | 7.4 : 1 | 2.7 : 1 | 2.9 : 1 | 5.6 : 1 |
| Inset `#0E0326` | 16.8 : 1 | 7.3 : 1 | 2.8 : 1 | 2.8 : 1 | 5.4 : 1 |
| Panel `#0B0221` | 17.1 : 1 | 7.3 : 1 | 2.8 : 1 | 2.8 : 1 | 5.5 : 1 |
| Raised `#1A0B38` | 15.5 : 1 | 7.0 : 1 | 2.8 : 1 | 2.6 : 1 | 5.0 : 1 |
| Hover `#26144A` | 13.9 : 1 | 6.5 : 1 | 2.8 : 1 | 2.3 : 1 | 4.5 : 1 |
| Charcoal `#211C30` | 14.0 : 1 | 6.7 : 1 | 2.9 : 1 | 2.3 : 1 | 4.5 : 1 |
| Plum `#3C096C` | 12.3 : 1 | 5.8 : 1 | 2.5 : 1 | 2.0 : 1 | 4.0 : 1 |
| Plum Deep `#10002B` | 16.9 : 1 | 7.2 : 1 | 2.8 : 1 | 2.8 : 1 | 5.5 : 1 |

Tie on Shirt is 16.9 : 1, Shirt on Accent is 6.0 : 1, and Shirt on Accent Hover (`#8B3FD0`) is 4.8 : 1. All body text passes AA. Disabled text (35%) is exempt.

Accent is just under 3 : 1 on every surface (2.3 to 2.9), so it is **never body text** and never the only signal; pair it with a shape or a word (the send arrow, a check, a label). **Focus rings are Shirt**, which works on every surface. The steps between surfaces are small (adjacent surfaces differ by 1.03 to 1.17 : 1), so check on a real screen and widen one here if it disappears.

### Status colors

An error is Error-colored (a border, an icon and a message), matching the vision: input disabled, border red, message explains. Success and warning get no new hues; use an icon and text. If this turns out not to be enough, add one muted amber and one muted green here, not ad hoc in the app.

A Code Task's status in the Tasks list is the one place with hues of its own: the task number and the small label under it are colored by status, so the word is always there too. Measured on Raised and on Hover:

| Status | Hex | On Raised | On Hover |
|---|---|---|---|
| Review | `#F5B544` | 10.1 : 1 | 9.0 : 1 |
| Blocked | `#F0686E` | 6.0 : 1 | 5.4 : 1 |
| Building | `#5AA9F0` | 7.3 : 1 | 6.5 : 1 |
| Ready | `#5FC98A` | 8.9 : 1 | 8.0 : 1 |
| Revise | `#E58AD0` | 7.7 : 1 | 6.9 : 1 |

### Tokens

Same names on every platform. Web: CSS custom properties. Swift: an asset catalog color set per token (single appearance, dark).

```
--donna-canvas: #07001A;
--donna-inset: #0E0326;
--donna-panel: #0B0221;
--donna-raised: #1A0B38;
--donna-hover: #26144A;
--donna-plum: #3C096C;
--donna-plum-deep: #10002B;
--donna-accent: #7B2CBF;
--donna-accent-hover: #8B3FD0;
--donna-charcoal: #211C30;
--donna-error: #E05A55;
--donna-shirt: #F4EBE1;
--donna-tie: #10002B;
--donna-status-review: #F5B544;
--donna-status-blocked: #F0686E;
--donna-status-building: #5AA9F0;
--donna-status-ready: #5FC98A;
--donna-status-revise: #E58AD0;
```

---

## Icon

The Donna icon is a woman's suit jacket from the front, with no tie: a Plum (`#3C096C`) jacket with notched lapels, open over a Shirt-colored blouse whose neckline curves down to a point, on an Accent (`#7B2CBF`) background that also forms the lapels. Source of truth is [`public/icon.svg`](../public/icon.svg) (512 × 512 viewBox, square, full-bleed).

- **Full-bleed square** — `icon.svg` has no baked-in rounded corners or padding. iOS, iPadOS, and macOS apply their own mask; the sign-in screen rounds it with CSS (`border-radius: 22%`).
- **Rounded favicon** — [`public/favicon.svg`](../public/favicon.svg) is the same drawing clipped to a rounded square (corner radius 112 of 512, the same 22%) with transparent corners, because a browser tab doesn't round anything. `favicon.ico` (16/32/48) is rasterized from it.
- **Derived files** — `apple-touch-icon.png` (180), `icon-192.png` and `icon-512.png` (the web app manifest's icons; the 512 is also listed as `maskable` for Android) are rasterized from `icon.svg` and stay square. Regenerate every derived file whenever an SVG changes; never edit them by hand.
- **App icons** — Xcode's 1024 × 1024 App Icon asset is exported from `icon.svg` when the native app is created. The watchOS and Home Node apps use the same icon.
- **Don't** — add a tie, recolor it, add a wordmark inside it, round the corners of the square files, or place it on a light background.

### Sign-in screen

Anyone who isn't signed in sees the icon centered on Canvas, rounded like an app icon, with one line of text and one field under it: the email address, then the 6-digit code. The primary button is Shirt with Tie text. The two pages that arrive from an email (the sign-in link, and "sign out everywhere") use the same frame with a single button. This replaced the old static landing page.

---

## Typography

- **System fonts** — `ui-sans-serif` stack on the web (renders as SF Pro on Apple devices), SF Pro in the native apps. No custom typefaces to ship or license.
- **Scalable text** — web: `rem` sizes and no fixed pixel text, so the browser's text size is respected; native: Dynamic Type text styles.
- **Monospace** (SF Mono) for code, file paths, and CSV/edit views.
- Hierarchy comes from weight and opacity (Shirt 100% / 65% / 35%), not extra colors.

---

## Components

The chat, file and code components, the approval card, and the header, lists, tab bar and task view below are built; quick capture and notifications are first drafts. See vision UI section for behavior.

- **Chat history** — one continuous conversation on Canvas, texting-style. Josh's bubbles are Charcoal with Shirt text, on the right; Donna's are Plum with Shirt text, on the left. Every corner is round (20px) except where consecutive bubbles from one sender meet: those sit 2px apart with square inner corners, so a run reads as one bubble cut by thin lines. Runs are 10px apart. Donna usually answers in one bubble and may split a reply into several when the content calls for it, each preceded by the typing dots.
- **Time and sources** — nothing is printed under bubbles. Tapping any bubble shows its time; on Donna's bubbles the same line has "N sources", which opens a bottom sheet of what she used. A small centered date ("Today", "Yesterday", or "Tuesday, Nov 24" for older days, with no time) marks each new day. There are no ratings.
- **Header** — one slim bar and nothing else: 48px, Raised, at the top of the lists column on wide screens and at the top of the screen on a phone. The chat has no header of its own. At the left the icon from [`public/icon.svg`](../public/icon.svg), 28px, corners rounded 22% as on the sign-in screen. At the right three figures, `$0.42 | $12.30 | $42.37`: spent today, month to date, and projected for the month, in Shirt 65% with tabular numerals, the `|` separators in Shirt 35%. A month with nothing spent shows `$0.00` three times. They aren't tappable and there's no menu; a screen reader hears them in words: "Spent today $0.42, month to date $12.30, projected for the month $42.37". Today and the month start at midnight in Josh's timezone, and the projection is month to date ÷ days elapsed (today counts) × days in the month, worked out in code. `/cost` stays for the breakdown by purpose. Sign-out and notifications happen by talking to her or in the Settings drawer; search happens by talking to her.
- **Tab bar** — phone only (under 768px), at the bottom of the screen: five equal tabs, Chat, Projects, Tasks, Drafts, Files, each an icon over a small label. Panel, with an Inset hairline above it and room under it for the home indicator. The selected tab is Shirt and heavier, the others Shirt 65%; no Accent, no badges, no counts. The app always opens on Chat, a reload included. The input shows on Chat only.
- **Lists column** — from 768px, the left column: the header, then tabs for Projects, Tasks, Drafts and Files (styled as a repo's tabs: the selected one Shirt, heavier, underlined), then the list. Panel, with an Inset hairline on its right. Under 1200px it and the chat are equal halves; from 1200px the chat is 700px wide and the lists column takes the rest, with no maximum. The column is fixed and its list scrolls inside it, while the page itself scrolls the messages. Cards and rows are Raised on the Panel. Every list is read-only and fetched again each time its tab is shown. Empty, a list says so in a centered Shirt 65% line: "No projects yet.", "Nothing in flight.", "No drafts or ideas.", "No files yet." On a phone each list fills the space between the header and the tab bar, at full width, with the same cards and rows.
- **Lists** — the list has 16px of room around it on a phone and 20px from 768px, with clear space between its groups and between the cards and rows in a group. *Projects* is project cards under Active, Parked and Proposed. *Tasks* is what's in flight, grouped by repo, with no status sub-headers: within a repo the rows run review, blocked, building (with revise), ready, in queue order. A row in Tasks shows its status by color: the task number in the status's color with a tiny uppercase label under it naming the status (Review amber, Blocked red, Building blue, Revise pink, Ready green; see Status colors). A quiet Refresh button (the retry arrow and "Refresh", Shirt 65%, no fill) sits at the top right of Tasks; tapped, it reads "Refreshing…" and is disabled until the fresh list is in, and the rows shown stay until then. *Drafts* is drafts and ideas, grouped by repo, with no status color and no Refresh. A task row is its number (small, tabular) and title, and in Tasks a `PR #51` link to GitHub when it has a pull request; the row opens the task view and the link opens GitHub. *Files* is file cards under "Kept", then "Recent, not kept", and a card opens the file viewer; a file deleted from the viewer leaves the list at once.
- **Project card** — a Raised card: the name (a little larger, with room under it), the project's repos, then its counts: "3 tasks · 1 draft", "1 task · no drafts", "No tasks · no drafts". No summary is shown; it stays in the data. Each repo is a link styled as a tag: monospace Shirt text on an Accent fill, small and rounded, Accent Hover under a pointer and the Shirt focus ring, opening the repo on github.com in a new tab (on an iPhone that opens the GitHub app when it's installed). The tags are the one Accent fill besides send. Tasks counts what's ready, building, blocked, in review or sent back for changes; drafts counts drafts and ideas. Cards sit in two equal columns in the wide layout (from 768px), and one column on a phone; they flow left to right then down, and cards in a row stretch to the same height. The card itself isn't a button and tapping it does nothing: only its tags are links. Every repo belongs to a project, so there is no "Not in a project" group.
- **Chat input** — fixed to the bottom, full width. When it's empty and unfocused it collapses to a slim bar with the plus, the `/` command button, a "Message Donna" tap target and a disabled send, so more of the conversation shows. Tapping it opens a Raised field three lines tall that grows to six, then scrolls. The plus (attach) and the `/` button are bottom-left and send is bottom-right; send is the one Accent button. With a keyboard and mouse, Enter sends (as do Cmd+Enter and Ctrl+Enter) and Shift+Enter is a new line; on the phone Enter is always a new line and the button sends. A new line continues a markdown list. Tab and Shift+Tab indent and outdent a list item on a desktop. The focus ring is Shirt.
- **Action buttons** — when Donna offers to do something only the app can do (sign out, turn notifications on), a Shirt button sits under her reply. Tapping it does it and the button reads "Done".
- **Approval cards** — what Donna wants to do outside herself sits under her reply as a Raised card, 14px radius, the same width as a file card. Top to bottom: one line saying what and where in Shirt, heavier ("Comment on fibermade-app #42"); under it in small Shirt 65% the title of the issue it is about and how long ago it was proposed; then the exact text she will post on an Inset box, as plain text with nothing rendered away, so nothing can hide in it (a long draft scrolls inside the box); for a label change, a row per label ("Add", then the label as an outlined pill); a Shirt 65% note saying what a tap does and who it is posted as, and why this one asks when it mentions someone or the repo is public; then **Approve** (primary, Shirt with Tie text) and **Decline** (secondary, with a Hover outline). There is no editing on the card: a different wording is asked for in the chat. After the tap the buttons go and one line says what happened: "Posted · View on GitHub" with a check mark (the link in Shirt, underlined); "Declined. Nothing was posted." and "Replaced by a newer draft" in words alone. A failure takes Error: an Error outline on the card, an Error icon, and the reason in words ("Not posted. #31 no longer exists on GitHub."). When nobody knows whether it went through, the line says exactly that and never "Not posted". A draft too long to see whole says so under its box, in Shirt: "This is long (40 lines). Scroll the box to read all of it before you tap." A card that asks to stop asking is the same card with the question as its heading ("Stop asking before commenting in fibermade-app?"), "10 of 10 approved as written" over a row of ten small dots (Shirt when earned, Hover when not), and **Stop asking** and **Keep asking**. Trust taken back needs no tap, so it is not a card: a small Shirt 65% line with a check mark under her reply. Nothing on the card is purple.
- **Attachments** — the plus opens a bottom sheet (Choose a file, Choose a photo, Cancel). Chosen files upload at once and sit as chips above the text, inside the field, each with a remove button: a thin Shirt line along the bottom while it uploads, and an Error border with the reason when it is refused ("Unsupported. Text, PDF and images only", "Too large. Max 10 MB"). Send waits until every chip is ready, and a line under the field says why. A message may be only chips.
- **Typing indicator** — three dots in a Donna bubble that bounce in turn (a deliberate exception to the quiet principle; reduced-motion users get static dots). No progress messages and no "thinking" text: it should feel like texting, not like watching a tool work.
- **Errors** — all in Error red with an icon and words, never color alone, and the input stays usable. A message that didn't send keeps its bubble with "Not delivered. Tap to retry" under it. If she couldn't answer, a centered line says "Donna couldn't reply." with Try again. While offline a slim strip above the input says messages will send when you're back. A bad attachment's chip explains itself.
- **Buttons** — primary is Shirt with Tie text; secondary is transparent with Shirt text. Accent fills are reserved for send (the repo tags on project cards are the one exception). A destructive button (the file viewer's Delete) is outlined: Error text and an Error border, never a fill.
- **Code blocks** — Plum Deep inside Donna's bubble (Canvas in Josh's), with a monospace font, a language label and a copy button. No syntax coloring. Josh's own fenced blocks (triple backticks) get the same treatment in his bubbles; the rest of what he types is never read as markdown.
- **File cards** — a file is one small card wherever it appears: an icon, the name, and a second line saying what it is ("CSV · 1,284 rows · 48 KB") or what happened to it ("Edited · Replaced 14 matches of …"). Sent files sit at the top of Josh's bubble, on Canvas at 45%; an image shows a thumbnail. Files Donna created, edited or opened sit under her reply on Raised. A kept file's card carries a small outlined **Kept** badge, everywhere, following the keep switch. Tapping a card opens the viewer. The Files list shows the cards under "Kept" and "Recent, not kept".
- **Input** — a full-width textarea with a bar beneath it: at the left a 30×30 plus (attach) and a 30×30 `/` button side by side, at the right a 30×30 send button. What Donna has cost is in the header, not here. The plus and the `/` button are Hover-filled (a Shirt plus, a Shirt 65% monospace slash), so send stays the one Accent button.
- **Discussion mode** — a 30×30 round button after the `/` button in the input's bar, labelled "Discussion mode". Off, it is outlined (a Shirt 35% line, a Shirt 65% bubble icon, no fill); on, it is solid Shirt with a Tie icon, so it reads at a glance and is never mistaken for the Accent send button. The state is kept on the server, so it is the same on the phone and the desktop and survives a reload. While on, every message stays in the mode until Josh turns it off. Donna is then given no tool that changes a file or reaches outside herself (the GitHub writes), and is told not to recommend changes until the discussion is over; memory, people, projects, her character and approvals already waiting are unchanged. Josh's message and her reply are both marked `discussion` in `messages.meta`. Turning it off sends nothing and starts no reply. Background memory work keeps running.
- **Eval mode** — `/eval` turns it on and, typed again, off; Donna can also turn it off when Josh says he is done. Like discussion mode the state is kept on the server. Entering posts one Donna bubble, written by code, saying what is waiting for review; leaving says "Out of eval mode." on this device only. Every message said while it is on, and the weekly report, has the Eval Line. Nothing said in it becomes memory. There is no button for it: it is a review session, not a setting to leave on.
- **Command picker** — the `/` button opens a Panel list floating just above the input (20px radius, a soft shadow): every command (`/cost`, `/decline`, `/doc`, `/eval`, `/models`, `/people`, `/settings`), alphabetical, never filtered, each a monospace name over a Shirt 65% one-line description. A command that takes arguments shows them after its name as a Shirt 65% hint (`/doc repo doc`). It never runs past the top of what's visible (the keyboard included) and scrolls inside itself. Tapping a command puts it in the field without sending, with a space after it when it takes arguments; tapping outside, Escape or `/` again closes it.
- **Settings drawer** — `/settings` opens a bottom sheet like the sources sheet, titled "Settings". Each setting is a Raised row (label, a Shirt 65% hint, a control on the right); the notifications switch is Hover when off and Shirt with a Tie knob when on. Sign out and Sign out everywhere are secondary buttons; Done is primary. A result or error shows as a small line under the rows, Error red for a failure. New settings are added as rows.
- **Command answers** — `/people` and `/cost` answer as an ordinary Donna bubble; `/cost` is where the spend is broken down by purpose, which the header doesn't show. Projects, repos, tasks, drafts and files have no command: they are the lists beside the chat, and typing `/projects` is an ordinary message to Donna. `/decline` declines every approval that is waiting and says how many there were. `/doc` opens what it names in the viewer and leaves its card behind; with several matches Donna asks which ("Two docs match. Which one?") over a card for each, and with none she says so in words. With missing arguments it answers with how to use it. Each answer lives only on this device until reload, and none reaches Donna.
- **CI chips** — a pull request's CI is a small Inset pill: a mark and words ("#48 Passing" with a check, "#16 Running" with a dashed ring, "#12 No CI" with no mark). Failing is the one that takes Error: an Error outline and an Error cross, and it still says "Failing". CI is never color alone, and the ring doesn't spin. Where a chip carries a label of its own ("PR #48"), the result is still said out of sight for a screen reader, and a card's short name is followed by its counts, labels and CI as its description.
- **Lookup cards** — when `/doc` finds several matches, each is a Raised card under her bubble: a book icon, the name (with its owner when it isn't Josh's own account), and a line saying what it is, a doc's path in monospace. Repos are no longer listed as cards in the chat; they appear as labels on project cards.
- **File viewer** — Panel. On the phone a full-screen sheet over everything, the header and the tab bar included; from 768px it opens inside the lists column, under the header, covering the tabs and the list until it is closed, so the chat never gives up space. Header: the name, the primary action (Edit for markdown, a "Read-only" label for CSV and text, Open original for a PDF or image) and Close; under it the keep switch (Accent when on) with a line saying what it means. Body by kind: rendered markdown, a CSV as a table with a sticky Inset header and striped rows, a PDF as the text Donna reads in monospace under "Page N" labels, text in monospace, an image. Edit mode is visually distinct so Josh always knows which he's in: the whole viewer goes Inset, the header becomes Cancel, the name over "Editing", and Save, and the body is one monospace textarea. A refused save shows an Error-bordered banner with "Keep mine" and "Take Donna's". Details (added, modified, size, last edited by, version, download) expand at the bottom, and end with Delete, an outlined Error button, out of the header so it can't be hit by accident. Tapping it asks in place, naming the file ("Delete "launch-plan.md"?", and that Donna can bring it back), with Delete and Cancel; confirmed, the file is soft-deleted as Donna's `delete_file` does, the viewer closes and the file leaves Files. Donna can restore it when asked. A Code Task's spec and attachments have no Delete: they belong to the task.
- **Repo, issue, pull request and doc views** — the same viewer, read-only: no keep switch and no edit mode, and one outlined **GitHub** link in the header that opens the same thing there. One view opens over another (a repo, then one of its issues, then the pull request that closes it); the top-left button is then a back chevron, not Close, and going back finds the view underneath as it was left.
  - *A repo*: its name, a line of project, Private or Public and last push, and three tabs with counts (Docs, Issues, Pull requests). The selected tab is Shirt, heavier, with a Shirt underline. Issues opens first: open issues on Raised cards under a header per milestone ("Launch · due Jan 25 · 5 open", soonest due first, "No milestone" last), each with outlined label pills and a CI chip naming its pull request ("PR #48"), or "No PR". An underlined "Show closed issues" brings in closed ones a page at a time. Docs are listed by path in monospace.
  - *An issue or pull request*: the repo and number in Shirt 65%, the title, then a wrapping row of a filled state pill (Open, Closed, Draft, Merged), outlined labels, milestone and author; a pull request also shows its branches in monospace and "Closes #44" as a link. An issue leads with a card for each pull request that closes it, with its CI chip. A pull request leads with its CI on Raised: "CI failing" in words with "on 3f9c2a1, the latest push", then a row per check (mark, name, "Failed · 2m") that opens the run on GitHub. The body is rendered markdown; comments follow in order under a small uppercase count.
  - *A doc*: its path in monospace as the title, "donna · Read-only · synced 20m ago" (when Donna's copy last changed; she doesn't know when the commit was made), rendered markdown, and Details (path, repo, size, synced) at the bottom. One that isn't stored, because it is too large or isn't text, says which and points at GitHub; in a repo's Docs tab it is listed like the others with a small "not stored" beside it, and opens to that note.
- **Task view** — the same viewer, opened from a row in Tasks or Drafts, read-only: the task's title, under it in Shirt 65% "Task 37 · donna · Building · Read-only", an outlined `PR #51` link to GitHub when it has a pull request, then its spec as rendered markdown. Back and Close as for any view, and no other control: changing a task happens in the chat.
- **Comments** — a person's comment is a Raised card with their name in Shirt and the date in Shirt 65%; a review comment adds the file and line in monospace. One of Orc's own is quieter: on Inset, Shirt 80%, a size smaller, signed "Orc" in place of the account it posted from. It is the tool reporting, not a person talking.
- **Tables and checklists** — text synced from a repo is GitHub's markdown, so in these views (and only there) tables and task lists render: Orc's Decisions table, an issue's acceptance criteria. A table has an Inset header and hairlines, sits in its own rounded box, and scrolls sideways inside it so it never widens the page. Checkboxes are shown, not editable. Donna's own replies still have no tables. Raw HTML is dropped everywhere, so a marker like `<!-- orc:issue -->` never shows, and images are never loaded. A link written against the page it sits on (`domain.md`, `#memory`) goes to that place on GitHub, in a new tab; one that can't be resolved is drawn as its words alone.
- **Quick capture** — a single Raised field that gets out of the way; same tokens as chat input.
- **Notifications** — system styling only; Donna's icon and plain text.

### Platform layout

- **iPhone (web, installed to the Home Screen), under 768px** — the header on top, the tab bar at the bottom, and between them the chat or one list. Neither the header nor the tab bar scrolls; the chat keeps its own scrolling thread, with the input pinned above the tab bar and riding above the keyboard. Anything opened (a file, repo, issue, pull request, doc or task) covers the whole screen as a full-screen sheet, tab bar included.
- **iPad and Mac (web), from 768px** — two columns: the lists column on the left, the chat on the right with no header of its own. Equal halves under 1200px; from 1200px the chat is 700px and the lists take the rest. The page scrolls the messages; the input is pinned to the bottom of the chat column with room under the last message so it never hides it, and the lists column stays fixed while the page scrolls. A new message scrolls to the bottom only if the page was already there. Anything opened shows in the lists column under the header, never over the chat. The mockups are in Donna on Code Task 38.
- **Native apps (later)** — the same chat in SwiftUI. **Watch** is capture only: dictation, then a confirmation, on Canvas with Shirt text.

---

## Decisions

Settled:

- **Type scale** — 1rem (16px) for messages and inputs, which also stops iOS zooming on focus; 0.8125rem for errors and notes; 0.75rem for dates, times and labels. Weight and opacity carry the hierarchy.
- **Status hues** — none added. Error red with an icon and words has been enough.
- **Motion** — the typing dots, and nothing else.
- **Mockups** — live in Donna on their Code Task, approved by Josh before building.

Still open:

- A spacing grid, once there is more than one screen to keep consistent
- Haptics and sound for capture confirmation (native apps)
