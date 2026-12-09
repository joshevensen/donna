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

## Shipped

Phases 1 to 6.1 are built and in daily use. Each one's scope, design and decisions are in its tech doc; what Donna can do today is in the [README](../README.md).

| Phase | What it gave Donna | Doc |
|---|---|---|
| 1 — Foundation, Conversation + Memory | The server, `costs`, one permanent conversation, hybrid retrieval, Facts, People, daily extraction, a versioned character profile | [`tech/phase-1.md`](tech/phase-1.md) |
| 2 — Web chat | The React web app (installable on the iPhone), emailed-code sign-in, Web Push, `/` commands | [`tech/phase-2.md`](tech/phase-2.md) |
| 3 — Files + Archive Memory | Text, PDFs and images in the chat, a viewer, deterministic edits, kept files that join retrieval | [`tech/phase-3.md`](tech/phase-3.md) |
| 4 — GitHub, read-only | A GitHub App synced into Donna's tables, projects tied to repos, the first tool bundle | [`tech/phase-4.md`](tech/phase-4.md) |
| 5 — Graduated Autonomy | The action log, confirm-first approvals, trust earned per action type and repo | [`tech/phase-5.md`](tech/phase-5.md) |
| 6 — Tasks + Code Work | Code Tasks specced with Donna, a queue, unattended Claude Code runs that leave a PR for Josh to merge | [`tech/phase-6.md`](tech/phase-6.md) |
| 6.1 — Donna's own plugins | The `donna` and `donna-run` plugins and the `/api/v1/plugins` contract, with a test keeping client and routes together | [`tech/phase-6.1.md`](tech/phase-6.1.md) |

Changes made between phases as Code Tasks get a doc of their own when they change the design: [`tech/lists.md`](tech/lists.md) (task 38) puts read-only lists of projects, tasks, drafts and files beside the chat, with a header for what Donna costs.

Still open from earlier phases, moved forward rather than lost:

- Merging comes later, per repo, never offered after a count (Phase 5)
- Presence "doing it for him", with work done first and surfaced ready to approve (Phase 5; the full form arrives in Phase 7)
- The personal eval set's runner (Phase 1; now Phase 6.2)

## Phase 6.2 — Evals

Design in [`tech/phase-6.2.md`](tech/phase-6.2.md) (approved 2026-12-07; built, in review).

A way to test any change to Donna against Josh's real life in an afternoon instead of by vibes. It is the base for choosing models (6.3), and it also covers prompt and character changes. The vision names the eval set a durable asset and says to rerun it when a new model arrives.

- Keep what a reply was made from: each reply's memory block (retrieval, Facts, People, tools offered), so a replay sees what Donna saw. Flagged examples don't keep it today
- Build the set from real conversations and Code Task runs: Josh's flagged good and bad replies (Eval Cases), plus personality and boundary cases (pushes back, never sycophantic, doesn't pad, no romance, no "I missed you")
- A runner that replays the set against a chosen model or prompt and records each result and its cost in `costs`
- Scoring: code where an answer can be checked (a tool was called, a file was saved, a Fact was or wasn't written); a judge model only for what needs judgment (voice, pushback), with a one-line reason in the PR
- A report that compares two runs: score and cost per case, and what changed
- Per task kind, not one score: a model can be fine for tagging and wrong for replies

**Done when:** a model or prompt change can be replayed against the set and compared with the last run before it ships.

## Phase 6.3 — Model catalog

Design in [`tech/phase-6.3.md`](tech/phase-6.3.md) (user stories approved 2026-12-07; built, in review).

Donna knows which models exist, what they cost and what each is good at for the work she does, and picks the cheapest one that does a task well. Her models are fixed in `config/donna.php` today.

Vision check: the vision lists "model routing tables and cost-juggling logic" as the absorb layer, to keep thin and easy to delete. This phase is kept to a catalog, a score per task kind from the eval set, and a plain-code choice. No router sits in front of messages.

- A `models` table: every model version, its status (current, older, deprecated), its price per million tokens, and when it was last checked. The pricing now in `config/donna.php` moves here
- A defined list of capabilities, an enum in code and starting from what Donna already does (reply, tagging, extraction, and the work done by her tools). It grows only when a real task needs a new one
- A join of model and capability with the eval score and the cost per run. The choice is code: the cheapest model whose score clears a threshold. A model never picks a model
- A scheduled artisan command keeps the catalog current: new models, prices, deprecations. Its facts are code, not a model call
- A new model gets one model call that proposes where Donna should use it (a first guess for each capability, with reasons). Nothing goes live until Josh approves it, and the eval run then replaces the guess with measured scores
- A switch of a task's model is proposed, never made on its own, and goes through the approval flow
- `/models` lists each model with its price and capabilities, read from the tables with no model call

**Not here:** a Haiku pass on every message, and sub-agents that delegate to cheaper models. Decide from the data: look at where the money goes in `costs` and pin heavy tool work (web search, long reads) to a capability if that is where it adds up.

**Done when:** the reply, tagging and extraction models are read from the catalog, a new model appears in it without a deploy, and `/models` answers.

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
