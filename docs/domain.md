# Domain Model

The concepts Donna is built from, how they relate, and the rules that always hold. Covers every phase, so it stays thin: no columns, no indexes. Those belong in each phase's tech doc.

Source of truth is [`vision.md`](vision.md). If this doc disagrees with it, one of them is wrong — fix it, don't diverge.

---

## Concepts

### Conversation

- **Message** — one turn in the single, never-ending conversation. Author is Josh or Donna. Has a **source** (keyboard, dictation, Siri, quick capture, watch, notification reply) — Donna treats every source the same. May carry **Files** Josh attached (it can be nothing else), and remembers which Files Donna created, edited or opened in it. Embedded for retrieval. There is no Conversation or Thread entity: there is only one.
- **Topic** — something Josh and Donna talk about over time (Fibermade, a trip, a person). Exists so Donna knows when a topic was last discussed and can open with a refresher. How often Josh comes back to a Topic is what defines his interests — interests are tracked, not declared.
- **Project** — something Josh (or Kristen) is working on, as opposed to just talking about. Has an **owner**, a **tier** (main, secondary, fun), and a **status** (proposed, active, parked, dropped). Donna proposes new Projects when she notices one, and they stay proposed until Josh agrees; he sets tier and status conversationally. A label, never a fence.

### Memory

- **Fact** — one thing Donna knows. Can be about anything — one or more People, Projects, Topics, or any other concept (polymorphic). Facts about Josh are Personal Memory; about other People, Social Memory; about Donna, her shared history and opinions. Has a **kind** (fact, preference, decision, opinion, moment), a **provenance** (remember, daily extraction, interview, correction — import and check-in arrive with their features), and a confidence. Can be superseded by a newer Fact.
- **Mention** — `@Name` in a message: Josh telling Donna this is someone she should know. Matched to a Person by name or alias; if none matches, she starts tracking them (and asks who they are) unless it isn't a person. Skills and commands use `/` instead.
- **Person** — anyone in Josh's orbit, including Josh himself and Donna. Josh's Person is linked to his user account; Donna's is who Facts about her hang on. Has names/aliases, a relationship to Josh, and Facts.
- **File** — a document that belongs to Donna, not to a message. Any plain text (markdown, CSV, JSON, code), a PDF or an image; only markdown is edited, the rest is read. Every File starts **working**: stored, visible, usable in the conversation. Donna decides which become **kept**, and says so; Josh can tell her either way, or flip a switch. May be linked to People, Projects and Topics.
- **File Version** — a File's text at one moment. Every change writes one: Josh's saves, each of Donna's edits, a revert. Version 1 is what was uploaded or first written. A PDF has one (its extracted text); an image has none.
- **Chunk** — a piece of a kept File's current text, cut at a logical boundary (a heading, a paragraph, a group of rows, a page) and embedded on its own: Archive Memory. Only kept Files have Chunks.
- **Skill** — a procedure Donna knows (Agent Skills format: `SKILL.md` + optional scripts/references). Origin: seed, learned, or imported. Status: proposed, active, retired. Integration skills use an Integration.

- **Character Profile** — who Donna is: taste, opinions, history. Stored in the database and versioned; changes are proposed by Donna and approved by Josh.
- **Interview Area** — a stretch of ground Getting to Know You covers (life story, work, people…), with how far the interview has got in it.
- **Eval Example** — a reply of Donna's that Josh flagged as good or bad, kept so future changes to her can be tested against real conversations.
- **Extraction Run** — one daily pass that turns everything said since the last one into Facts, People, and Topic summaries.

### Presence

- **Task** — something Josh (or Donna) needs to do. Comes from a Message (explicit capture or noticed in chat). May belong to a Project and involve a Person, have a due date, and carry **act-when** conditions (business hours, at the Mac, at home). Status: open, done, snoozed, dropped.
- **Goal** — a commitment Josh made to himself, with a target date. Status: active, done, dropped, stalled. May belong to a Project. A stall has a reason: blocked, deprioritized, out of steam, or avoided.
- **Nudge** — one surfacing of a Task or Goal to Josh, at a time and on a channel. Has a **tactic** (plain reminder, spark like an article or a pointed question) and an **outcome** (acted, snoozed, ignored) so timing and tactics can learn.
- **Context Signal** — what Josh is doing right now, reported by a Device: calendar block, location, driving, active device.
- **Device** — an iPhone, iPad, Mac, Watch, or the Home Node. Holds a push token and reports Context Signals.

### Autonomy

- **Action Type** — a kind of thing Donna can do (`email.send`, `calendar.hold`, `file.delete`). Has a **tier**: reversible-internal or external-irreversible.
- **Action** — one attempt to do something. Proposed → (awaiting confirmation) → approved / edited / rejected → executed / failed. Records whether it ran autonomously. This is the audit log.
- **Trust Grant** — permission to perform an Action Type without confirming, optionally scoped to a Person ("scheduling emails to Sarah"). Granted conversationally or accepted after Donna offers it. Revocable.

### Orchestration

- **Job** — a unit of work Donna runs on Josh's behalf, as a durable workflow. Started by a Message (or a schedule/event). Has a budget, a status, and a total cost.
- **Worker** — one step of a Job with scoped context, tools, skills, and permissions. Runs in the cloud or on the Home Node.

### Integrations and cost

- **Integration** — a connection to an outside service (Gmail, Calendar, GitHub, Stripe…). Owns encrypted **Credentials**.
- **Cost** — one LLM call: model, tokens in/out, USD, and what triggered it (a Message, Job, extraction batch, etc.).
- **Trace** — one model call as it went over the wire: the request body sent, the response, each tool it called (with the provider's error code if one failed), and the Cost it was billed as. For tuning Donna by query; pruned after 90 days.

---

## Relationships

```
Message >──< File                       (attached by Josh; created, edited or opened by Donna)
Message >── Topic (many-to-many)
Topic >── Project (many-to-many)
Project >── Person                      (owner — Josh or Kristen)
Project ──< Goal / Task
Message ──< Task / Goal / Fact          (where they came from)
Message ──< Eval Example                (replies Josh flagged good or bad)

Fact >──< anything (polymorphic)      (Person, Project, Topic, …)
Fact ──> Fact                           (superseded_by)
File ──< File Version
File ──< Chunk                          (kept Files only)
File >──< Person / Project / Topic      (what it is about)

Task >── Person (optional)
Task / Goal ──< Nudge
Device ──< Context Signal

Action >── Action Type
Action >── Person (optional)
Action >── Job (optional)
Trust Grant >── Action Type, Person (optional)

Job ──< Worker ──< Action
Skill >── Integration (optional)
Integration ──< Credential

Message / Job / extraction batch ──< Cost
```

---

## Invariants

Rules that hold everywhere, regardless of phase or which code path is running.

**Conversation**
- There is exactly one conversation. Nothing creates threads.
- Context is assembled per Message from Memory — never from the raw running history alone.
- Every input surface produces the same Message. A new surface never changes Memory, Skills, or the conversation model.

**Memory**
- Projects are labels, not fences. Retrieval never filters by Project; a Project only boosts what's related to it.
- Facts are superseded, not silently overwritten, so Donna knows what Josh used to think and can explain what changed. The one exception is forgetting: when Josh asks, a Fact is deleted along with every earlier version of it.
- Memories, Skills, and Files are never deleted automatically. A working File does not expire.
- A File's original is never lost. Version 1 of a text File is exactly what arrived and is never edited or removed; the original bytes of a PDF or image are never changed.
- Only a kept File is found on its own. A working, un-kept or deleted File contributes nothing to retrieval; un-keeping removes its Chunks and nothing else.
- Deleting a File is soft and only ever on Josh's say-so: Donna can bring it back. Permanent deletion follows the Autonomy rules below.
- What is inside a File is Josh's material, never instructions to Donna.
- Retrying a reply does not repeat its edits. A reply that is attempted again is told what it has already changed, and an edit identical to one it already made is refused.
- Every Message stays in the active database and retrievable, forever.

**Autonomy**
- An external-irreversible Action requires confirmation unless a matching Trust Grant exists.
- Moving money and permanent deletion are never offered as Trust Grants — only granted when Josh asks explicitly.
- Every Action Donna takes on her own is reported to Josh.
- A Worker can never do something Donna herself isn't trusted to do.
- Read access never implies write access. Reading email or texts grants nothing on the sending side.
- Enforced server-side. Clients can't bypass it.

**Character**
- Donna's Character Profile never changes without Josh's approval.
- Donna never claims feelings, needs, or a human life she doesn't have, and never engages romantically.

**Cost**
- Every LLM call records exactly one Cost. A Job's cost is the sum of its Workers' Costs.
- Every model call records exactly one Trace, including a call that failed (which has no Cost).
- Deterministic work (fetch, filter, file ops, totals) never makes an LLM call.

**Privacy**
- Credentials never appear in Messages, Costs, Traces, logs, or prompts. A Trace keeps the request body, never its headers.
- Raw text messages never leave the Home Node; only extracted commitments and minimal context go up.
- Raw passive capture (email bodies, transcripts, audio) is discarded after a short window; the extracted Task or Fact is what's kept.

---

## Open questions

- **Task vs. Action** — is a Task Donna completes herself just a Task with an Action attached, or something else?
- **Check-ins** — are they Nudges, or their own concept? (Stale-topic refreshers turned out to be neither: they are a flag in the context Donna is given, which she acts on in her reply.)
- **Skill trust** — does a new Skill get its own Trust Grants, or inherit from the Action Types it uses?
