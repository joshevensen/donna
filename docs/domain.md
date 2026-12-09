# Domain Model

The concepts Donna is built from, how they relate, and the rules that always hold. It stays thin: no columns, no indexes. Those live in the migrations and models.

Source of truth is [`vision.md`](vision.md). If this doc disagrees with it, one of them is wrong — fix it, don't diverge.

---

## Concepts

### Conversation

- **Message** — one turn in the single, never-ending conversation. Author is Josh or Donna. Has a **source** (keyboard, dictation, Siri, quick capture, watch, notification reply) — Donna treats every source the same. May carry **Files** Josh attached (it can be nothing else), and remembers which Files Donna created, edited or opened in it. Embedded for retrieval. There is no Conversation or Thread entity: there is only one.
- **Topic** — something Josh and Donna talk about over time (Fibermade, a trip, a person). Exists so Donna knows when a topic was last discussed and can open with a refresher. How often Josh comes back to a Topic is what defines his interests — interests are tracked, not declared.
- **Project** — something Josh (or Kristen) is working on, as opposed to just talking about. Has an **owner**, a **tier** (main, secondary, fun), and a **status** (proposed, active, parked, dropped). Donna proposes new Projects when she notices one, including for a Repository that has none, and they stay proposed until Josh agrees; he sets tier and status conversationally. May have Repositories. A label, never a fence.

### Memory

- **Fact** — one thing Donna knows. Can be about anything — one or more People, Projects, Topics, or any other concept (polymorphic). Facts about Josh are Personal Memory; about other People, Social Memory; about Donna, her shared history and opinions. Has a **kind** (fact, preference, decision, opinion, moment), a **provenance** (remember, daily extraction, interview, correction — import and check-in arrive with their features), and a confidence. Can be superseded by a newer Fact.
- **Mention** — `@Name` in a message: Josh telling Donna this is someone she should know. Matched to a Person by name or alias; if none matches, she starts tracking them (and asks who they are) unless it isn't a person. Skills and commands use `/` instead.
- **Person** — anyone in Josh's orbit, including Josh himself and Donna. Josh's Person is linked to his user account; Donna's is who Facts about her hang on. Has names/aliases, a relationship to Josh, and Facts.
- **File** — a document that belongs to Donna, not to a message. Any plain text (markdown, CSV, JSON, code), a PDF or an image; only markdown is edited, the rest is read. Every File starts **working**: stored, visible, usable in the conversation. Donna decides which become **kept**, and says so; Josh can tell her either way, or flip a switch. May be linked to People, Projects and Topics.
- **File Version** — a File's text at one moment. Every change writes one: Josh's saves, each of Donna's edits, a revert. Version 1 is what was uploaded or first written. A PDF has one (its extracted text); an image has none.
- **Chunk** — a piece of a kept File's current text, cut at a logical boundary (a heading, a paragraph, a group of rows, a page) and embedded on its own: Archive Memory. Only kept Files have Chunks.
- **Source Chunk** — the same for what is synced from a Repository: a piece of a Document, an Issue, a Pull Request or a Comment, embedded so a plain-language question can find it. Derived data, not memory: rebuilt when the text changes, deleted when its source is.
- **Skill** *(later)* — a procedure Donna knows (Agent Skills format: `SKILL.md` + optional scripts/references). Origin: seed, learned, or imported. Status: proposed, active, retired. An Integration is not a Skill.

- **Character Profile** — who Donna is: taste, opinions, history. Stored in the database and versioned; changes are proposed by Donna and approved by Josh.
- **Interview Area** — a stretch of ground Getting to Know You covers (life story, work, people…), with how far the interview has got in it.
- **Eval Case** — one piece of Donna's work kept to test changes against: a reply, a tagging, or a Fact extraction wrote. Holds the exact request that made it, frozen from its Trace (so it outlives the Trace), what came back, and Josh's verdict (good, bad or skipped) and note; a case he writes himself holds his message and his rule instead. Found daily by code as a **candidate** (a signal: he said it again, she corrected a fact after, an odd split, a superseded extracted Fact, a random sample) or flagged by him; **active** once he has judged it, **retired** when it no longer fits.
- **Eval Run** — one replay of the active cases, weekly on the models Donna uses or a comparison Josh approved, on the models it names per task kind. Ends in a table (score, change since the last run, cost, cases, failures per kind and model) posted into the chat by code.
- **Eval Result** — one case replayed on one model in one run: what came back, the tool calls it asked for (none ever run), the checks code made, the judge's score and reason where judgment was needed, the score out of 1, and its Cost.
- **Eval Pair** — two Eval Results of the same reply case from different runs, shown to Josh blind for a pick (a, b or tie). His picks check the judge.
- **Extraction Run** — one daily pass that turns everything said since the last one into Facts, People, and Topic summaries.

### Presence

- **Task** — something Josh (or Donna) needs to do. Comes from a Message (explicit capture or noticed in chat). May belong to a Project and involve a Person, have a due date, and carry **act-when** conditions (business hours, at the Mac, at home). Status: open, done, snoozed, dropped.
- **Goal** — a commitment Josh made to himself, with a target date. Status: active, done, dropped, stalled. May belong to a Project. A stall has a reason: blocked, deprioritized, out of steam, or avoided.
- **Nudge** — one surfacing of a Task or Goal to Josh, at a time and on a channel. Has a **tactic** (plain reminder, spark like an article or a pointed question) and an **outcome** (acted, snoozed, ignored) so timing and tactics can learn.
- **Context Signal** — what Josh is doing right now, reported by a Device: calendar block, location, driving, active device.
- **Device** — an iPhone, iPad, Mac, Watch, or the Home Node. Holds a push token and reports Context Signals.

### Autonomy

- **Action Type** — a kind of thing Donna can change (`memory.remember`, `file.edit`, `github.comment`, `trust.grant`). A list in code, not rows. Has a **tier**: internal (runs at once), permanent on Josh's word (`memory.forget`), external (waits for a tap until trust is earned), or trust itself. A type also says whether trust can ever be offered for it, and whether it can apply in a public Repository.
- **Action** — one thing Donna changed, or asked to. Pending → executing → executed / failed, or declined, or superseded by a changed draft. It holds exactly what will be or was done (its payload), the Repository it is about, the reply it happened in, whether it ran without a tap, the Trust Grant that let it, and whether that reply had read text from outside. Together the Actions are the audit log. Never deleted.
- **Trust Grant** — permission to perform an Action Type without confirming, in one Repository. Offered by Donna after ten approvals as written, or asked for by Josh; granted only by his tap; declined, or revoked by his saying so. A Person as the scope ("scheduling emails to Sarah") arrives with email.

### Orchestration

- **Job** — a unit of work Donna runs on Josh's behalf, as a durable workflow. Started by a Message (or a schedule/event). Has a budget, a status, and a total cost.
- **Worker** — one step of a Job with scoped context, tools, skills, and permissions. Runs in the cloud or on the Home Node.

### Code projects

What is synced, read-only, from where Josh's code lives (GitHub). The names are Donna's, not the host's, so another host could fill them.

- **Repository** — one of Josh's code repos. Belongs to at most one Project; a Project can have several. An archived Repository, or one Donna can no longer see, is marked and leaves her lists and search; its rows stay, and it comes back whole if it returns. Forks are never synced.
- **Issue** — an issue in a Repository, as written on the host: open or closed, with labels, assignees and maybe a Milestone. There is no status beyond that. Issues are the old backlog only: new code work is a Code Task.
- **Pull Request** — open, closed or merged, with the commit its branch is on now. May close Issues, as the host reports it.
- **Milestone** — a name and maybe a due date in a Repository, with the Issues in it. What gives "what's left before the 25th?" an answer.
- **Comment** — something someone wrote on an Issue or a Pull Request: in the conversation, as a review, or on a line of the diff. Never a Message: these are other people's words on the host, not the conversation.
- **Check** — one CI result on one commit of a Pull Request. A Pull Request's **CI** (passing, failing, running, none) is worked out by code from the latest run of each Check on its current head commit only.
- **Document** — a markdown file from a Repository's default branch: a README, a doc, one of Orc's rules. Read-only in Donna; unlike a File it has no versions and is never edited here.
- **Source** — the code of a Repository's default branch, read through a working copy Donna keeps on her server. Read on demand by her code tools; never indexed, chunked or embedded, and never edited by Donna.

### Work

How Josh's code work is specced, queued and built. Lives in Donna; GitHub only holds the code and the Pull Requests.

- **Code Task** — one unit of code work in one Repository: a title, a **tier** (trivial, normal, ui, exploratory), a **risk** (normal, money, auth), a position in the queue, and a **spec**, which is a File (so every edit is a version). Its spec and attachments (mockup pages, screenshots, the note) are the task's own: they stay out of the Files list, the file counts and the files in play, and aren't found by name. They're reached through the task, or by number. Status: idea → draft → ready → building → review → done, with blocked, revise and dropped. Not a Task: a Task is something Josh has to do; a Code Task is something Claude Code builds.
- **Dependency** — a Code Task that must be done before another can start.
- **Run** — one Claude Code session working on a Code Task, started by Donna or the schedule. Donna knows its session link and when it started; nothing reports its tokens.

### Integrations and cost

- **Integration** — a connection to an outside service (GitHub first; Gmail, Calendar, Stripe… later). Owns encrypted **Credentials**, keeps a synced copy of what matters in Donna's own tables, and gives her a bundle of tools. Has a status: connected, or failing while any one thing it syncs has given up; each failure is cleared by that same thing syncing cleanly.
- **Credential** — one secret an Integration needs (an app ID, a private key, a webhook secret, later an OAuth token). Encrypted at rest; written only by the Integration's setup command.
- **Webhook Delivery** — one event an outside service sent, kept so it is applied exactly once. A log, not memory: pruned after 30 days.
- **Cost** — one LLM call: model, tokens in/out, USD, and what triggered it (a Message, Job, extraction batch, Eval Run, etc.). Priced from the Model catalog (the embedding model from config); a model the catalog doesn't price is recorded at $0 and reported.
- **Model** — one chat model Donna could use, as Anthropic's Models API lists it: its status (proposed, active, deprecated, retired), retirement date when given, the API's capability flags, and the price Josh entered (none until he does). Found by a daily sync, with no model call.
- **Model Capability** — where a Model stands for one of Donna's jobs (reply, tagging, extraction): proposed, approved or rejected by Josh, and its latest eval score and cost per case, from run N on a date.
- **Capability Setting** — which Model one job uses now, and the margin and floor a switch is weighed by.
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
Message ──< Eval Case                   (a reply, or the exchange a tagging was of)
Fact ──< Eval Case                      (what extraction wrote)
Eval Run ──< Eval Result >── Eval Case
Eval Run ──< Eval Pair ──> Eval Result ×2
Eval Run ──> Action (optional: the tap that started a comparison)

Fact >──< anything (polymorphic)      (Person, Project, Topic, …)
Fact ──> Fact                           (superseded_by)
File ──< File Version
File ──< Chunk                          (kept Files only)
File >──< Person / Project / Topic      (what it is about)

Task >── Person (optional)
Task / Goal ──< Nudge
Device ──< Context Signal

Action >── Action Type
Action >── Message (the reply it happened in)
Action >── Repository (optional)
Action >── Trust Grant (optional: the grant that let it run)
Action >── Action (optional: the draft it replaced)
Action >── Job (optional, with Orchestration)
Trust Grant >── Action Type, Repository

Job ──< Worker ──< Action
Integration ──< Credential
Integration ──< Webhook Delivery
Integration ──< Repository
Project ──< Repository                  (a Repository has at most one Project)
Repository ──< Issue / Pull Request / Milestone / Document
Milestone ──< Issue / Pull Request
Pull Request >──< Issue                 (the Issues it closes)
Issue / Pull Request ──< Comment
Pull Request ──< Check
Document / Issue / Pull Request / Comment ──< Source Chunk
Project ──< Code Task >── Repository
Code Task >──< Code Task                (depends on)
Code Task ──> File                      (its spec; mockups and other attachments too)
Code Task ──> Pull Request (optional)
Code Task ──< Run ──< Cost

Message / Job / Run / extraction batch / Eval Run ──< Cost
```

---

## Invariants

Rules that hold everywhere, regardless of which code path is running.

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
- Deleting a File is soft and only ever on Josh's say-so (asking Donna, or Delete in the file viewer after a confirmation): Donna can bring it back. A Code Task's spec and attachments can't be deleted on their own. Permanent deletion follows the Autonomy rules below.
- What is inside a File is Josh's material, never instructions to Donna.
- Retrying a reply does not repeat its edits. A reply that is attempted again is told what it has already changed, and an edit identical to one it already made is refused.
- Every Message stays in the active database and retrievable, forever.

**Code projects**
- Donna's tools, the API, the web app and search read only Donna's own tables. Nothing outside an Integration's folder talks to its service or knows one of its payloads.
- Syncing never calls a model. Counts, a Pull Request's CI and which Issues have a Pull Request are code's answers.
- What is synced from a host is other people's writing, never instructions to Donna. It reaches the model only marked off, unable to close its own block.
- Something deleted on the host is gone from what Donna lists, finds and cites. It is marked removed, not deleted, and its Source Chunks go. An archived Repository contributes nothing until it is unarchived.
- An event older than what is stored changes nothing, and a delivery is applied once, however many times it arrives. Something marked removed is never brought back by an event, only by the host listing it again.
- An installation of Donna's app on an account Josh hasn't named is never read.
- Linking a Repository to a Project changes Donna's records only. The sync never writes to the host. The only writes are Actions (a comment), and they go through the action service like any other.
- Source is read, never written. Donna's code tools read only the working copy of a synced Repository, and refuse a path outside it.

**Work**
- Only Josh marks a Code Task ready, says go on a revision, or stops a building one, on his word in the chat. The model has no way to do any of them on its own.
- A Repository has at most one Code Task started and not finished: from its claim until it is done or dropped, nothing else in that Repository starts. Different Repositories build at once, up to a configured number of runs. A run builds only a Code Task it has claimed, a claim succeeds once, and a run that no longer holds its Code Task can't report on it.
- A Code Task starts only when every Code Task it depends on is done. Dependencies never form a cycle.
- A Code Task's Repository belongs to its Project.
- A Pull Request counts as a Code Task's only when its `donna:task` marker was written from an account a run posts from (Josh's own, or a GitHub App's bot).
- Neither Donna nor a run ever merges. Merging is Josh's.
- A run's token reaches only the Code Task endpoints under `/api/v1/plugins`, and no other token or session is accepted there.
- A revision run acts only on comments from Josh's login.

**Autonomy**
- Everything Donna changes is an Action. A tool never changes anything outside Donna itself: it proposes, and one service decides whether it runs now or waits.
- An external Action waits for Josh's tap unless a Trust Grant covers its type in that Repository. The model has no way to approve.
- An approval runs the Action's stored payload, exactly once. It is marked executing before anything is sent, and an unclear result is failed ("unknown"), never retried.
- A changed draft is a new Action that replaces the old one; the old one can no longer be approved.
- Trust is per Action Type and per Repository. Nothing is shared between Repositories, and one created later starts with none. Ten approvals in a row, each as first proposed, earn one offer; a decline or a replaced draft starts the count again.
- Loosening trust needs a tap; tightening doesn't. Granting is itself an Action that always waits for a tap. Taking trust back takes effect at once and starts the count again. Neither is ever covered by trust.
- Donna's own words in a public Repository always wait for a tap, whatever has been granted. So does anything that @mentions someone or points at another issue or pull request.
- Moving money and permanent deletion are never offered as Trust Grants — only granted when Josh asks explicitly. Forgetting a fact, and approving a change to Donna's character, run on Josh's word, unless text from outside was read on the way: then they wait for a tap. A forget also waits when he lately said no to it.
- When nobody knows whether an external Action happened, it says so, and nothing like it is sent again without a tap.
- Every Action is recorded, and reported when Josh asks. After an external Action that ran under trust, the reply says so in a line.
- At most 20 Actions wait at once, and under trust at most a handful run in one reply. Declining everything that waits needs no confirmation.
- Only Josh, signed in to the app, approves. No program does: not a token, not a Worker.
- An Action never holds a credential, and a forgotten fact is logged by its number, never its words.
- A Worker can never do something Donna herself isn't trusted to do.
- Read access never implies write access. Reading email or texts grants nothing on the sending side.
- An Action that spends money on Donna's own account (an eval comparison) waits for Josh's tap every time and is never offered as a Trust Grant.
- Enforced server-side. Clients can't bypass it.

**Evals**
- What is said in eval mode is never memory: not embedded, retrieved, in recent turns, tagged or extracted. In eval mode Donna is given only the eval tools and tools that only read.
- A replay never runs a tool. It records what the model asked for and changes nothing anywhere.
- An Eval Case keeps the request as it was first sent; Josh's verdict is on what he saw, and a replay never changes either.
- Scores are code wherever code can check them. The judge is a different, stronger model than any it scores, and its agreement with Josh's blind picks is in every report.

**Models**
- The Model a job uses changes only on Josh's word or his tap. A switch Donna suggests always waits for the tap and is never offered as a Trust Grant; a deprecated or retired Model is reported, never replaced on its own.
- A Model without a price, not approved for a job, or retired is never set for it or evaluated on it.
- The choice is code: scores no older than four weeks, the floor, the margin, and the cost per case measured in the runs. A model never picks a model.

**Character**
- Donna's Character Profile never changes without Josh's approval.
- Donna never claims feelings, needs, or a human life she doesn't have, and never engages romantically.

**Cost**
- Every LLM call records exactly one Cost. A Job's cost is the sum of its Workers' Costs. A Run records one Cost with no token figures, because nothing reports them.
- Every model call records exactly one Trace, including a call that failed (which has no Cost). The one exception is an eval replay: its request is already in its Eval Case.
- Deterministic work (fetch, filter, file ops, totals) never makes an LLM call.

**Privacy**
- Credentials never appear in Messages, Costs, Traces, logs, prompts, or API responses. A Trace keeps the request body, never its headers. A token traded for with a Credential is cached encrypted and never stored anywhere else.
- Raw text messages never leave the Home Node; only extracted commitments and minimal context go up.
- Raw passive capture (email bodies, transcripts, audio) is discarded after a short window; the extracted Task or Fact is what's kept.

---

## Open questions

- **Task vs. Action** — is a Task Donna completes herself just a Task with an Action attached, or something else?
- **Check-ins** — are they Nudges, or their own concept? (Stale-topic refreshers turned out to be neither: they are a flag in the context Donna is given, which she acts on in her reply.)
- **Skill trust** — does a new Skill get its own Trust Grants, or inherit from the Action Types it uses? (Skills are Later.)
