# Phases

The order Donna gets built in. Each phase is a working Donna Josh actually uses — not a layer of plumbing waiting on the next one.

Source of truth is [`vision.md`](vision.md); concepts are defined in [`domain.md`](domain.md).

## How phases work

- **One tech doc at a time** — `docs/tech/phase-N.md` is written just before that phase is built, using what the previous phases taught. Later phases here are intentionally rough.
- **Docs first, together** — each phase doc starts with an interview: Claude reads the relevant vision sections and asks Josh, a few questions per round, about what the vision doesn't answer — real situations from his life, not implementation. From that, Josh and Claude write the doc together: user stories first (Josh's call), then the technical design (Claude's call, discussed with Josh), and UI mockups once there's UI. Josh approves the finished doc. The data model says what writes every table, so nothing is defined that nothing fills.
- **Built in one shot** — once approved, Fable implements the phase doc in a single pass, no milestones. The doc references whatever else it needs (vision, domain model, prompts) and makes reasonable defaults rather than leaving decisions open. Before the PR is marked ready, an independent reviewer checks the diff against the doc: Phase 1's review found that nothing wrote `project_topic`, which the tests had missed because they set that data up by hand.
- **Setup outside the repo is written down** — anything a phase needs that isn't code (keys, accounts, Forge, DNS, devices) gets a file in [`docs/instructions/`](instructions/README.md) in the same PR, so Josh can set it up without asking.
- **Builds survive interruptions** — the build works on a branch, opens a draft PR early with a progress checklist from the phase doc, and commits and pushes after each larger area of work, ticking that area's checklist item in the same step. If a session ends or hits a usage limit, a new session resumes from the branch, the checklist, and the phase doc; nothing is lost.
- **Data is protected, not precious** — the database is never wiped casually; changes go through migrations. But this is a personal project, not a product with customers: basic backups are enough, and losing data would hurt, not end things.
- **Done means daily use** — a phase is finished when Josh is using it day to day, not when every bullet is checked. Leftover bullets move to a later phase.
- **Code projects first, web first** — Josh's main goal is to replace Claude and Claude Code, the Donna way, with Donna in charge of his code projects. Phase 1 is used through `php artisan donna:chat`; Phase 2 is a web chat that works on the Mac and the phone; Files (Phase 3), then Code Work, follow. The native apps wait for Presence, which can't work without Siri, Action Button capture and device context. Travel, email, driving and reminders come after.
- **This doc changes** — reorder, split, or cut phases as things are learned. Update it in the same PR as the change.

---

## Phase 1 — Foundation, Conversation + Memory

Donna runs on the real server, every call is accounted for, and she remembers. Memory is the product; everything after builds on it.

**Status:** built; awaiting daily use.

**Foundation**
- One Forge-managed droplet with Postgres + pgvector on it; droplet backups + database dumps to Spaces (the app itself doesn't use Spaces until Files, Phase 3)
- Sanctum token auth (one user)
- Laravel AI SDK wired to Anthropic behind a provider-agnostic interface; Voyage AI for embeddings (Anthropic has no embeddings model)
- Web search via Anthropic's server-side web search tool, so Donna can go find out instead of guessing
- `costs` table — every LLM call records a row
- Messages stored permanently, with their source
- Message endpoint + `donna:chat` artisan command, run from Josh's Mac against the deployed API (the terminal was later removed; the web app is the only client)
- Character profile in the database, versioned — version 1 is the profile Josh wrote, seeded by `CharacterProfileSeeder`. Cached as the start of the system prompt.

**Memory**
- Context rebuilt per message: current date, related messages, Facts, People, Skills (none yet)
- Hybrid retrieval — Postgres full-text + pgvector
- Personal and Social Memory — Facts and People, with provenance
- "Remember this" writes immediately
- Daily passive extraction via the Batch API
- Getting to Know You — an ongoing interview over days and weeks; the planning seed notes are pasted into chat
- Time awareness and stale-topic refreshers
- "What did you cost me this month?"
- Shared history — daily extraction also captures moments worth remembering between Josh and Donna (running jokes, calls she got right or wrong), stored as Facts about Donna
- Character growth — Donna proposes edits to her own profile; Josh approves; a new version is saved
- Start the personal eval set — Josh flags exchanges as good or bad examples from day one, plus personality and boundary cases (pushes back, never sycophantic, doesn't pad, no romance, no "I missed you"). A runner that replays them comes with the first prompt or model change, not before. Replaying a reply needs the memory Donna saw, which changes over time, and flagged examples don't keep it yet — saving each reply's memory block is worth doing before the runner.

**Done when:** Josh talks to Donna daily from the terminal and she recalls things he told her days ago without being prompted.

## Phase 2 — Web chat

The first front end, so Josh can leave the terminal. A web app he opens in a browser tab on the Mac and installs to the iPhone's Home Screen. It costs nothing to distribute and needs no Apple developer account. Detailed in [`tech/phase-2.md`](tech/phase-2.md).

**Status:** built; awaiting daily use. The keyboard, push and the installed app still need checking on Josh's iPhone.

- Chat UI per the vision and the mockup: one conversation, texting-style bubbles (replies as one bubble or several), typing dots, no progress messages, a collapsing input pinned above the keyboard, markdown and code blocks, errors and offline states, dark mode only
- Sign-in by emailed code and link, no passwords; Sanctum cookie sessions that last 30 days from last use, capped at 90 days; an email on every new sign-in with a sign-out-everywhere button
- Web Push for replies when the app isn't open
- Chat commands: natural language with a tap button, or the `/` command picker: `/settings` (notifications and signing out), `/projects`, `/people`, `/cost`
- Tapping a bubble shows its time; "sources" shows what she looked at. No ratings in the UI (Phase 1's flagging endpoint was later removed with the terminal; flagging happens by telling Donna in chat)
- The repo becomes one Laravel app at the root (no `api/` folder, `apple/` removed); this ships in the Phase 2 PR, and the Forge site's root directory changes with it
- The API gains a `web` message source, idempotent sends, retry, `after` polling, bubbles, sources and actions
- No attachments (Phase 3), no projects page, no menu

**Done when:** Josh uses the web chat daily instead of the terminal, on his Mac and on his phone.

## Phase 3 — Files + Archive Memory

Detailed in [`tech/phase-3.md`](tech/phase-3.md).

**Status:** built; awaiting daily use. The pickers, edit mode's keyboard, the viewer and a PDF's "Open original" still need checking on Josh's iPhone, and PDF text has not been tried on his real Stripe and Shopify files.

- Files — any plain text, PDFs and images, attached in the chat; create, view, manual edit (markdown), Donna-edit
- Deterministic operations without the LLM (replace, replace a section, rename, append, delete lines, revert, CSV queries)
- Working and kept files: Donna decides what to keep and says so; only kept files are chunked and embedded
- Chunking at logical boundaries + embeddings; kept files join per-message context, and show in "What I looked at"
- File viewer in the web chat (side panel on wide screens, sheet on the phone)
- Attachments in chat: the plus, chips, cards, `/files`

Moved ahead of the code-project phases because Josh wants files sooner: code projects don't need them, but nothing else waits on them either. Spaces, the Files storage, arrives here.

**Done when:** Josh keeps and edits files with Donna in the web chat.

## Phase 4 — GitHub, read-only

Donna learns what is going on in Josh's code projects, read-only. Nothing is changed, so trust doesn't have to exist yet. It's the first integration, so it sets the pattern the later ones follow. Doc: [`tech/phase-4.md`](tech/phase-4.md).

**Status:** built; awaiting daily use. Nothing has been run against real GitHub yet: the App has to be created and installed first ([`instructions/github-app.md`](instructions/github-app.md)), and the sync was only tested against copies of GitHub's payloads. The viewer for repos, issues, pull requests and docs still needs checking on Josh's iPhone.

- A GitHub App, read-only, installed on Josh's account and the `ptrnformat` org; its credentials encrypted on the server
- Repos, issues, pull requests, comments, CI and docs (READMEs, `doc`/`docs` markdown, Orc's rules and plugin docs) synced into Postgres by webhooks, with no model calls
- Projects tied to repos (a project can have several), so "what's the state of my projects?" has a real answer; Donna proposes a project for a repo that has none
- `/issue`, `/doc` and `/repos` show the raw text in the viewer at no cost; plain-language questions go to Donna
- Tool bundles: an integration's tools load only when relevant (`ToolSearch`)

**Done when:** Josh asks Donna about his code projects instead of opening GitHub.

## Phase 5 — Graduated Autonomy

Donna starts acting outside her own memory, so trust has to exist first. Small in what Josh sees, large in what Phases 6 and 7 build on. Doc: [`tech/phase-5.md`](tech/phase-5.md).

- A permanent log of everything she changes, her existing tools included. Actions, Action Types and Trust Grants, with confirm-first enforced on the server: a write outside Donna waits for Josh's tap, and the model can't approve
- Approvals in the web chat: a card with what she will post, **Approve** and **Decline**; a changed draft is asked for in chat. Approvals don't expire
- Trust is earned per action type and per repo after ten unedited approvals; granting needs a tap, taking back doesn't; each repo earns its own, and a public repo never runs a comment or an issue silently
- The first writes, on GitHub: comment, file an issue in Orc's format, add or remove a label from Orc's set that already exists in the repo (never create one, never merge). Filing issues and labels were retired in Phase 6; comments stay
- Reported only when asked, apart from one line after a trusted write
- Presence "doing it for him" — work done first, surfaced ready to approve (the full form arrives with Presence)

Merging comes later, per repo, never offered after a count.

**Done when:** Josh has Donna commenting, labelling and filing issues from the chat, approving each until she has earned trust, and can find everything she did in the log.

## Phase 6 — Tasks + Code Work

Josh and Donna write specs together; Claude Code builds them unattended and leaves a pull request for Josh to merge. Design in [`tech/phase-6.md`](tech/phase-6.md).

- Code Tasks in Donna: a versioned markdown spec, tier, risk, dependencies and a status. Only Josh marks one ready, says go on a revision, or stops a stalled one
- Spec sessions in the web chat: Donna proposes the tier, interviews and writes; Josh decides. Mockups are made in Claude Code with `/donna:mockup` and sent back with `/donna:update` (Orc's `/orc:task-mockup` and `/orc:task-update` until Phase 6.1)
- Donna reads the source of every synced repository (a working copy on her server, read-only tools), so specs fit the code
- The queue: dependency order, one task per repository from its start until it's done or dropped (review included), several repositories at once up to a configured limit (1 if parallel runs don't work on Max)
- Unattended runs as Claude Code cloud scheduled tasks with `/donna-run:build` (Orc's `/orc:task-build` until Phase 6.1), fired by Donna through the API trigger, with her own scheduler re-firing what didn't start. A draft PR first, tests from the acceptance criteria, CI green, a PR written for a two-minute review. Never merged by Donna or a run
- A small token-scoped API for the run: next, claim, report the PR, blocked, finished
- Donna follows each task's PR through the existing GitHub sync, brings a run's questions to Josh as push notifications, and reports stalls
- "What are you working on?" / "What's next?" answer from the queue
- The old GitHub backlog is turned into Code Tasks in the chat; Josh closes the issues
- Each code run records a cost row (trigger and duration; no token figures are available)
- The usage question gets answered with real data: how many runs a week fit in the Max pool alongside Josh's own sessions, and how often a run is rejected for limits
- Budgets are attempts, not dollars: a run stops after a fixed number of failed CI attempts and asks; Donna never re-queues a Code Task herself: one that asks, stalls or is stopped waits for Josh's go
- Jobs, Workers and durable workflows moved to Phase 7: code work doesn't need them

**Done when:** Josh can mark a spec ready, do something else, and come back to a green PR that he can review in two minutes and merge.

### Phase 6.1 — Donna's own plugins

The first real run failed at its claim: Orc's client and Donna's API had been built a day apart, in two repositories, against two readings of one contract. Donna's code-task skills move out of Orc into two Claude Code plugins in this repository, where one PR changes both sides and a test checks one against the other. Design in [`tech/phase-6.1.md`](tech/phase-6.1.md).

- `donna` (`/donna:mockup`, `/donna:update`) for Josh's own sessions; `donna-run` (`/donna-run:build`) only in the `donna-runs` cloud environment
- Both forked from Orc 2.2.0 and rewritten against Donna's API as built; Orc goes back to being Josh's own workflow
- The API moves to `/api/v1/plugins`; a claim's session URL is optional; the hold check answers `409`; the markers become `donna:`
- A contract test sends every request the real client makes through Donna's routes

**Done when:** a ready task's run claims it, opens its draft PR and reaches review, and Josh's mockups go through `/donna:mockup` and `/donna:update`.

## Phase 7 — Presence v1 + the native iOS app

Donna comes to Josh. The native app starts here, because Presence needs what the web can't give: Siri, the Action Button, and device context.

**App (`Donna` target only)**
- iOS first; the iPad and Mac versions follow. Chat reuses what the web chat taught
- Dictation via SpeechAnalyzer
- Quick capture — iPhone Action Button / widget; on the Mac, hotkey + menu bar field
- Siri via App Intents ("tell Donna…")
- APNs with actionable notifications (done / snooze / open)
- Context Signals — calendar, location, driving, active device
- UI starting points from the original vision draft: max chat width 600px centered on Mac with no panel open; input shows up to 15 lines then scrolls; three input rows (text / controls: settings + mic left, paperclip + submit right / attachment tags, only when present); initial load of the last 2–3 days

**API**
- Jobs and scoped Workers on durable workflows, parallel by default, moved from Phase 6. Durable workflows are introduced here; reminders that wait and follow-ups that chase need them
- Per-job budgets and cost totals — including the declined attempts of refusal fallbacks, which Phase 1 doesn't record yet
- Checkpoints — jobs pause for confirmation and resume
- "What are you working on?" grows from Code Tasks to every job in flight
- Tasks and Goals — captured explicitly or noticed in chat
- Rule-based timing — not while driving or in a calendar block, batch at transitions
- Code nudges, moved from Phase 4: a PR waiting on Josh's review, a task blocked on his answer, a spec waiting for "ready"
- Nudges with outcomes, persistent until done; "done," "snooze," "tomorrow" from chat or notification
- "What's on my plate?"
- Accountability — stall detection, asks why, dial set conversationally
- Active memory check-ins
- First personal integrations: Gmail, Google Calendar; starter skills: Correspondence, Briefing

**Done when:** Josh uses the app daily, captures land in under five seconds, and nudges arrive at moments he can act on them.

## Phase 8 — Home Node

- `DonnaNode` — headless macOS agent, login item, outbound over Tailscale
- Runs Workers dispatched from the cloud; Mac-only jobs queue while offline
- Messages read access + on-device triage (Foundation Models)
- EventKit (Reminders, Calendar), Shortcuts

## Later

Unordered until earlier phases make the order obvious.

- Passive Capture — email (could follow Gmail), texts (needs Phase 8), wearable
- Agent Skills (`SKILL.md`): the loader, `/skill-name`, importing Josh's Claude skills, and the Research starter skill (moved from Phase 4)
- Skill learning loop — create, refine, propose, retire
- Memory curation job
- Retrieval tuning on real data — a similarity floor for message and fact search, which Phase 1 doesn't have
- Scheduled character review — Donna periodically reviews shared history on her own and proposes profile edits
- AI-judged nudge timing (once there's outcome data)
- `DonnaWatch` capture app
- Travel starter skill
- Voice output (TTS) setting
- A Mac app (hotkey and menu bar capture) if the web chat in a tab isn't enough
