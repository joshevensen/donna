# Phase 5 — Graduated Autonomy

Donna starts acting outside her own memory, so trust has to exist first. The first writes are on GitHub: a comment, a label that already exists, a new issue. Each waits for Josh's tap until he has approved ten of that kind unchanged, and then she can do them on her own. Everything she changes, her existing tools included, goes into a permanent log. This phase is small in what Josh sees and large in what later phases lean on: Phase 6's workers inherit this enforcement, and Phase 7's "doing it for him" is built on it. Scope is in [`phases.md`](../phases.md); concepts and invariants in [`domain.md`](../domain.md); the rules this enforces in [`vision.md`](../vision.md) (Graduated Autonomy); the integration it writes through is [`phase-4.md`](phase-4.md).

**Status:** built; awaiting daily use. Approved by Josh on 2026-11-30, with the mockup. Written from the discussion with Josh on 2026-11-29 and revised with him on 2026-11-30 after a review. Where the build had to depart from this doc, the text below has been corrected and the change is listed under [What changed while building](#what-changed-while-building). **Nothing has been run against real GitHub:** the build could not reach GitHub's API, so the writes were tested against responses written to GitHub's documented shapes, and the App's write permission, the owner's approval email, the push notification and the card on a real iPhone are all Josh's to check ([`verify-setup.md`](../instructions/verify-setup.md#actions-and-approvals)).

**Mockup:** eight phone screens on one canvas, [open the artifact](https://claude.ai/artifact/Ba8SouGtJLeuCukL8ryvBP) (private to Josh). The source is kept in [`phase-5/mockup/`](phase-5/mockup/) so the design survives if the link doesn't. They are static drawings of: a comment waiting for a tap; a draft replaced after "shorter"; a new issue and a label change waiting; the card after a tap (posted, declined) beside one still waiting; three failures; the offer to stop asking in one repo, with its ten-dot count, and a public repo that never gets it; a trusted comment's one-line report, a mention that still asks, and trust taken back; and the push notification. The label names are examples. Where the mockup and this doc disagree, the doc wins.

---

## User Stories

### Approving what she wants to do outside herself

- I ask her to comment on an issue, to file an issue ("write that up as an issue"), or to label one ("mark #42 ready"). She writes it, and under her reply is a card showing exactly what she will post and where, with **Approve** and **Decline**. Nothing reaches GitHub until I tap Approve.
- Even when I dictate the exact words, I still tap, until she has earned trust for that kind of thing in that repo. She can't tell my words from words a hostile issue talked her into, and the server can't either.
- If I want it worded differently, I say so in the chat ("shorter", "say Tuesday, not Monday"). She proposes a new version, and the old card shows that it was replaced. There is no editing on the card.
- If I decline, it is dropped. She is told what I declined recently and doesn't propose it again. That is her judgment, not a rule in code: if she does anyway, it is one more card to decline, and nothing runs without my tap.
- An approval waits as long as I take. It doesn't expire. A push notification says an approval is waiting, and tapping it opens the app.
- If what I approve has gone stale (the issue was deleted, say), the card says so in plain words and nothing breaks.
- She can't approve for me. Only my tap in the app can.
- If approvals pile up, I type `/decline` and everything waiting is declined at once.
- If GitHub hasn't been given write access yet, she says so before proposing anything, and says how to fix it.

### Earning trust

- After I have approved ten of one kind unchanged, in the same repo, she offers to stop asking: "I've commented on ten issues for you unchanged. Want me to just handle those?"
- If I say yes, a card asks "Stop asking before commenting on issues?" and only my tap grants it. Saying yes in the chat is not enough.
- Trust is per repo. Every repo earns its own ten, and nothing carries over: ten approved comments on `donna` do nothing for `ptrnformat`. A repo created later starts with none.
- In a public repo she never comments or files an issue on her own, however many I have approved. What she writes there is visible to anyone, and a hostile issue could talk her into posting something she shouldn't. Those always wait for my tap. Labels carry no words of hers, so they can earn trust there like anywhere.
- A decline, or a draft I had her change, starts the count again. So does taking trust back: she offers once more only after ten new unedited approvals. I can still give trust back at any time by asking, without waiting for ten.
- I can take trust back by telling her ("check with me before commenting on ptrnformat"). That takes effect at once with no card. I can name a repo, a project or an account ("everything in ptrnformat"). It applies to the repos in it at that moment. Giving it back needs a tap, one repo at a time.
- Once she is trusted, she posts straight away and her reply says so in a line ("Commented on #42."). Nothing else about it is reported unless I ask. A comment or an issue that `@mentions` someone, or points at another issue or pull request, still asks every time, even when she is trusted, because it notifies a real person.

### What she can do on GitHub

- Comment on an issue or a pull request.
- File an issue, written in Orc's `idea` format so `/orc:ship {number}` can pick it up.
- Add or remove a label from **Orc's set**, and only one that already exists in that repo. She never creates one. Orc defines the set, and Phase 6 adds it to Orc, so until then there are no labels to apply and she says so.
- What she writes appears in her own copy straight away. It doesn't wait for GitHub's webhook.
- Never in this phase: editing or deleting anything on GitHub, closing or reopening, creating labels, merging, or anything in a repo she doesn't sync.

### The log

- Everything she changes is written to a permanent log: what, where, when, in which reply, whether I approved it or trust did, and what happened. That includes everything her existing tools change: memory, people, projects, files and repo links. I read it directly in the database, or in the server's logs. There is no screen for it.
- Reading isn't logged as an action. Her searches and lookups stay in the traces, which are kept for 90 days.
- She doesn't report what she did unless I ask. "What did you do today?" gets an answer from the log. The one exception is the line above after a trusted GitHub write.
- "Forget that" works as it does now: my saying so is enough, and no card appears. The one exception is a reply in which she read text from GitHub or a web page. Then she asks first, in case that text talked her into it.

### Not in this phase

- **Merging.** Whether a merge is safe depends on whether that repo auto-deploys, so it will be its own kind of action, granted per repo, never offered, only when I ask for it. See [Later: merging](#later-merging).
- Creating labels, editing or deleting GitHub content, closing or reopening issues.
- A screen for browsing the log, and approving from buttons in a notification (that needs the native app, Phase 7).
- Reminders about approvals that are waiting. Nudges are Phase 7.
- Workers and jobs (Phase 6), and the full "doing it for him" (Phase 7). The design leaves a place for both.

---

## Design

Where this section is silent, follow Laravel and React best practice, `CLAUDE.md` and the Boost guidelines, and note notable choices in the PR. If something turns out to be wrong in the code, deviate, say why in the PR, and update this doc in the same PR.

### Delivery

- Build on a branch with a draft PR and a checklist from this doc, ticked per push, as `CLAUDE.md` says. Never merge.
- Build order for the checklist: (1) the `actions` table, the action types, the service every action goes through, and the rule that a retried reply doesn't repeat one; (2) her existing tools into the log, with a test that fails for a tool nobody classified; (3) approvals: the API, the card, the push line and her context; (4) trust: offers, grants, repos that need their own; (5) the GitHub writes and the App's new permissions; (6) instruction files and the doc changes.
- API in Pest feature tests with GitHub faked, as in Phase 4; web in Vitest and a few Playwright flows with the API mocked.

### What's decided and why

| Decision | Choice | Reason |
|---|---|---|
| Where it is enforced | On the server, in one service every action goes through (`App\Actions\Actions`). A tool that writes outside Donna never calls the outside service itself: it proposes an action, and the service decides whether it runs now or waits. The model has no tool that approves. | `vision.md`: "Enforced server-side. Clients can't bypass it." A rule the model is asked to follow is not a rule: issue text she reads can ask her to break it. |
| What an approval approves | The exact payload stored when the action was proposed. The approval runs that, and nothing the model says afterwards can change it. A new wording is a new action that replaces the old. | An approval that can be altered after the tap is not an approval. |
| Action types | A list in code (an enum), not a table: a key, a tier, whether trust can be offered for it, and whether trust can ever apply to it in a public repo. | Nothing about them changes at runtime. It also makes "every tool is classified" a test. |
| What is an action | Anything Donna changes: a fact, a file, a link, a post on GitHub. Reads aren't. | Reads change nothing and are already in the traces. A log that included them would bury what matters. |
| The unit of trust | An action type in one repo. Ten unedited approvals in that repo earn an offer. Nothing is shared between repos. In a public repo, comments and issues never earn it. | Josh's call. One repo's habits can't unlock another, and it is what makes merging possible later. Public repos are visible to anyone, so text she posts there is never silent. |
| Loosening needs a tap, tightening doesn't | Granting trust is an action that always needs a tap. Revoking trust takes effect at once. | If saying yes in chat could grant trust, a hostile issue could grant it. Taking trust away can't hurt. |
| Taking trust back | At once, and it resets the count: she offers again only after ten new unedited approvals. Josh can give trust back at any time with a tap. | Josh's call. Otherwise the ten approvals that earned the old grant would still be in the log, and she would offer again on her next reply. |
| Editing a draft | By chat only. A changed draft replaces the old one and counts as an edit. | Josh's call. It keeps the card simple and the correction is itself something she learns from. |
| Expiry | None. | Josh's call. Staleness is handled when the approval runs, not by a clock. |
| Reporting | Everything is logged. Nothing is reported unless asked, except one line in the reply after a trusted GitHub write. | Josh's call. This amends the invariant "every action Donna takes on her own is reported". |
| Labels | A label has to be in Orc's set and has to already exist in the repo. Orc owns the set; the repo is checked live when the action is proposed. | Josh's call. Orc is where the status labels are defined, so Donna reads them from there instead of keeping a list that could drift. Checking the repo live avoids syncing labels and subscribing the App to another event. |
| After a write | The response from GitHub goes through the same importer the sync uses. | Her copy is right straight away, and there is one place that knows what a GitHub payload looks like. |

### Action types

| Tier | What happens | Action types |
|---|---|---|
| **Internal** | Runs at once. Logged. | `memory.remember`, `memory.correct`, `person.save`, `project.propose`, `project.update`, `interview.update`, `character.propose`, `reply.flag`, `repository.link`, `file.create`, `file.edit`, `file.rename`, `file.keep`, `file.link`, `file.delete` (soft), `file.restore`, `file.revert` |
| **Permanent, on his word** | Runs at once on Josh's say-so, unless the reply read text from GitHub or a web page: then it waits for a tap. Never offered for trust. | `memory.forget` (logged without the text that was forgotten; it also waits when he lately said no to forgetting that fact, or a card for it is already waiting), `character.decide` (approving a change to who she is; it also waits when the proposal itself was written in a reply that read outside text; rejecting one never waits) |
| **External** | Waits for a tap, until trust is earned in that repo. Offered after ten. `github.comment` and `github.issue.create` always wait in a public repo. | `github.comment`, `github.issue.create`, `github.label` (add or remove) |
| **Trust itself** | Loosening always waits for a tap. Tightening runs at once. Neither is ever offered for trust. | `trust.grant` (needs a tap); `trust.revoke` (at once; it can name a repo, a project or an account, and applies to the repos in it now) |

Every tool she has is classified as one of these, or as read-only. A test fails for a tool that is neither, so a new tool can't skip the log.

### Data model

| Table | Columns and notes |
|---|---|
| `actions` | `id`, `type`, `tier`, `status` (`pending`, `executing`, `executed`, `failed`, `declined`, `superseded`), `repository_id` (nullable: the repo it is about, and the repo whose trust it is judged under), `summary` (one line written by code: "Comment on fibermade-app #42"), `payload` (jsonb: exactly what will be or was done; for `memory.forget`, ids only), `payload_hash`, `result` (jsonb: what came back, such as the comment's address), `error` (short, plain words), `message_id` (the reply it happened in), `operation_hash` (identifies it within that reply), `autonomous` (bool: it ran without a tap), `read_outside_text` (bool: the reply it came from read synced GitHub text or a fetched web page, recorded on every action so a silent change can be audited later), `trust_grant_id` (nullable: the grant that let it), `supersedes_id` (nullable), `proposed_at`, `decided_at`, `executed_at`, timestamps. Never deleted. Never holds a credential or a token. |
| `trust_grants` | `id`, `action_type`, `repository_id`, `state` (`offered`, `granted`, `declined`, `revoked`), `offered_at`, `granted_at`, `revoked_at`, `grant_action_id`, timestamps. At most one live row per type and repo. |

**Existing tables:** `repositories` is unchanged: whether a repo is public is the `private` column the sync already keeps, and the repository webhook keeps it current. `settings.installations` on `integrations` gains what each installation is allowed to do (its permissions, as GitHub reports them), so a missing write permission is known before anything is proposed. Nothing else changes.

Every table is written by something: `actions` by the action service, called from her tools and from the approval endpoints; `trust_grants` by the offer, by approving a `trust.grant` action, and by `trust.revoke`; the installation permissions by `donna:github` and the hourly catch-up. Nothing is defined that nothing fills.

### How an action runs

1. A tool proposes an action: its type, the repo it is about, and its payload. The service writes the `actions` row.
2. **Internal:** it runs now and the row is `executed`.
3. **External:** if a live grant covers its type in that repo, and the action isn't text going to a public repo, it runs now with `autonomous` set and the grant recorded. If not, the row stays `pending`, and the tool tells the model "waiting for Josh's approval: say what you are asking him to approve". The card goes under her reply.
4. **Approve:** `POST /api/v1/actions/{id}/approve`, which only a signed-in session can make: an API token is refused, so no program approves, a worker Donna runs included. The row is locked and must still be `pending`. The target is checked again (still there, repo still active, App still installed and allowed). The row becomes `executing`, and that is saved before anything is sent. The stored payload runs once. The row becomes `executed` or `failed`. A second tap returns the same result and runs nothing. A trusted action takes the same path.
   **Sent at most once.** If GitHub's answer is lost (a timeout, or the process dies while the row is `executing`), the row ends as `failed` with "Unknown whether it was posted: check GitHub", and is never retried. That the outcome is unknown is recorded on the row (`result.outcome`), so the card never says "Not posted" for it, and nothing of that type goes to that issue again on her own for a day, however it is worded: it waits for a tap. A redirect is never followed, since a redirected POST is sent on as a GET and would look like a success. The hourly catch-up settles any `executing` row older than ten minutes the same way.
5. **Decline:** `POST /api/v1/actions/{id}/decline`. The row becomes `declined`.
6. **A changed draft:** the tool accepts the id of a pending action it replaces, which has to be of the same type, in the same repo, about the same issue: one card can't knock out another. That row becomes `superseded`, and the new one records `supersedes_id`.
7. **At most 20 actions can be pending.** Past that, a proposal that would have to wait is refused and she says so; one that needs no tap is never held up by it. Under trust she does at most five things outside herself in one reply (`donna.actions.autonomous_per_reply`); the rest wait for a tap. `/decline` declines everything pending at once (`POST /api/v1/actions/decline`, run by the web app's command, not by the model). It is a tightening, so it needs no card. A hostile issue can fill the 20 but can't keep them filled, and the real ones are never silently dropped.
8. **When it fails, nothing is thrown.** A 403 ("Resource not accessible by integration") says GitHub hasn't approved write access for the App on that account. A 404 or 410 says it is gone from GitHub. A 422 gives GitHub's reason (text too long). Anything else says GitHub answered with its status, and that it may not have gone through. The reason is stored short and plain. The card shows it.

**A retried reply doesn't repeat what an earlier attempt did.** This is the Phase 3 rule for file edits, now for every action: the actions already recorded for the reply are told to her, and an identical one is refused as already done. A repeat inside one attempt is hers to make.

### Trust

- **The count** is worked out by code from the log: the last ten actions of that type in that repo since its last reset, in the order Josh decided them, all approved as first proposed. A repo's reset point is its last revoke. A decline, or a draft that was replaced, starts it again too. The number is `donna.actions.trust_after`, 10.
- **The scope** is one repo. Nothing is shared: approvals in one repo count only there, and a repo created later has no count.
- **Public repos.** `github.comment` and `github.issue.create` never run silently in a public repo (its synced `private` flag is false): no offer is made there, and a grant that exists for a repo that later becomes public stops applying while it is public. Labels can earn trust there. A private repo can still be written to by collaborators and bots, so every action records `read_outside_text`; if silent comments need holding back further, that is the data to decide with.
- **The offer** is made once. It is noted when the reply she was told to make it in is finished, and not repeated until ten more have been approved as written after it, whatever he answered.
- **Granting** is `trust.grant`: a pending action with its own card. Approving it makes the `trust_grants` row `granted`. Josh can also ask for it unprompted ("just handle comments from now on"): the same card.
- **Revoking** takes effect at once, and it resets the count. It always names where: a repo, a project or an account ("check with me before commenting on ptrnformat"), and sets `revoked_at` on the grant of each repo in it now. When a name could be more than one of those, it covers all of them: asking once more than he meant costs a tap. A repo with no grant but with approvals counting toward one gets a `revoked` row too, which is what resets its count. A card asking to loosen trust there is declined by it. A repo created later has none to revoke. Giving trust back is `trust.grant` again, for one repo: a card, with no wait for ten.
- **Under a grant,** an action of that type in that scope runs at once, `autonomous`, and her reply gets the one-line mention.
- **A mention always asks.** A comment or an issue whose text, or whose title, `@mentions` someone waits for a tap whatever she has earned, because it notifies a person. A mention is an `@name` or `@org/team` that isn't inside code and isn't part of an email address. So is a reference to another issue or pull request (`#123`, `owner/repo#123`, `GH-123`, or a link to one) *(unverified: whether GitHub notifies anyone for these; asking costs one tap)*. The approval still counts toward the ten.
- **What she is told** each turn: the approvals still waiting, what Josh declined recently, the grants she holds, and any offer she should make. They go under "Waiting on Josh" in her memory block.

### Existing tools

- Each tool that changes something records its action at the point it changes it, through one helper, so a call that was refused or changed nothing isn't logged as a change. The summary is written by code from what happened.
- Files already have versions with summaries, and facts already supersede. The action holds the summary and the ids, not a second copy of the content.
- The log starts at deploy. Nothing is backfilled.
- `forget_fact` is logged with the fact's id and no text: remembering what was forgotten would defeat it.

### GitHub writes

- Three tools join the GitHub bundle: `github_comment`, `github_create_issue`, `github_label`. Like the others they are deferred behind `ToolSearch`. They only propose; they never post. `grant_trust` and `revoke_trust` sit in the same bundle, since trust is per repo. One core tool is new: `action_log`, which reads the log for "what did you do today?".
- **The client gains writes:** create a comment, create an issue, add a label, remove a label, all through the same token exchange, rate-limit handling and error handling as the reads. Nothing else.
- **The App's permissions change.** Issues becomes read and write, which covers issues, comments and labels. GitHub's documentation accepts write on Issues or on Pull requests for a comment on an issue, so comments on pull requests should need nothing more; Pull requests becomes read and write only if a first real call says it must *(check the `X-Accepted-GitHub-Permissions` header on comment and label calls; labels weren't checked)*. GitHub emails each account's owner to approve the change, and until they do the installation keeps its read-only access. The App's event list doesn't change.
- **Orc's format.** A filed issue starts with Orc's `<!-- orc:idea -->` marker and follows its note format, so `/orc:ship {number}` picks it up. That knowledge stays in the `Orc` class.
- **After a label change the issue is fetched again** and imported, because GitHub's answer to a label write is the label list, which has no `updated_at`. For a comment or an issue the answer is imported as it is. The importer already ignores a payload older than what it holds, so a webhook that arrives late can't undo a write.
- **Limits.** A comment or issue body can be at most 65,536 characters. Titles are cut to GitHub's limit.
- **Labels come from Orc.** The `Orc` class reads Orc's label set from Orc's own docs, which Donna already syncs: the `Labels` heading of the Orc plugin's README in the `hexbyte` repo, a table of label and meaning. A label has to be in that set, and has to exist in the repo, checked with one live request when it is proposed and again just before it is added (GitHub would create a missing one *(unverified)*). Labels go on issues only: her copy of a pull request has none. One action can add and remove several, as the mockup draws. Orc doesn't publish a set yet, so until Phase 6 adds one the set is empty and a label action is refused with "Orc hasn't defined any labels yet". The label tool is built and tested here; it has nothing to apply until Orc does.

### The web app

- **The approval card** sits under her reply like a file card or an action button. It shows what will be done in one line, the repo, and the exact text she will post, as plain text with nothing rendered away (an issue's `<!-- orc:idea -->` marker shows), then **Approve** and **Decline**. After a tap it shows the result ("Posted · View on GitHub", "Declined", "Replaced by a newer draft", or why it failed). The mockup draws each state.
- **The thread** shows an approval from a message's `approvals`. Polling only fetches new messages, so a card under an older reply is asked about again when there is reason to: the app comes back into view, a new reply finishes (it may have replaced or declined it), or the card is being sent.
- **The push notification** for a reply that carries an approval starts with "Approval needed:" and the one-line summary. Tapping it opens the app.
- **Nothing else changes.** There is no log screen and no settings for trust: it is all in the chat.

### API

All under `/api/v1`, JSON, `auth:sanctum`.

| Endpoint | Detail |
|---|---|
| `POST /actions/{id}/approve` | Runs a pending action once. Returns the action. |
| `POST /actions/{id}/decline` | Declines a pending action. Returns the action. |
| `POST /actions/decline` | Declines every pending action (the `/decline` command). Returns how many. |
| `MessageResource` | Gains `approvals`: the actions waiting on or decided in that reply, each with its summary, the exact text, its repo and its status, and the draft it replaced. Trust taken back in the reply is listed too, as a line with nothing to tap. |

### Security

- **Text she reads is untrusted, and now it can try to make her act.** Every defence is in code: a write only runs after a tap or an earned grant; the model has no approve tool; an approval runs the stored payload only and is sent at most once; a grant needs a tap; and at most 20 approvals can wait.
- **Her own proposals are untrusted too until Josh sees them.** The card shows the text that will be posted, not a description of it.
- **A trusted write could leak what she remembers.** A hostile issue could ask her to repeat something from memory. Her reply would hold it, a trusted comment would post it with no tap, and no `@mention` would give it away. So text going to a public repo is never silent. In a private repo only collaborators and bots can write issues, so the risk is small, and it is accepted; `read_outside_text` records every case so it can be revisited.
- **Writes only reach repos she syncs,** on accounts named in `DONNA_GITHUB_ACCOUNTS`.
- **Credentials** stay out of `actions`: not in `payload`, `result` or `error`.
- **`memory.forget` has no card, by Josh's decision, except after outside text.** A hostile issue or page could try to make her forget a fact. When the reply read synced GitHub text (in her memory block, or through a GitHub tool) or a fetched web page, the action waits for a tap. This is a check in code, not a request to the model. So that the guard can't be stepped around in the next reply, a forget also waits when Josh lately declined forgetting that fact or a card for it is waiting (a corrected copy of the fact counts as the same fact), a waiting card is never run by proposing it again, and its card lists every version a tap would remove.
- **Approving a change to her character is guarded the same way.** Her character heads every prompt, so text that got her to rewrite it and then approve it would own every reply after. Josh's yes in the chat still approves one, unless outside text was read in the reply that wrote the proposal or the reply that approves it: then a card shows the whole profile and only his tap makes the change.
- **What this doesn't cover, and Josh should decide.** Both guards look at the reply being written (and, for a retry, at what its earlier attempts read). Text read in one reply can still shape a later, clean one, through what she said or saved. Closing that would mean a tap for every forget and every character change for some time after she reads anything from outside, which changes the story above, so it is left as it is and named here.
- **A mention can't be sneaked past trust.** The check is on the text that will be posted, made by code when the action runs.

### Code vs model in this phase

| Work | Code or model |
|---|---|
| Deciding whether an action runs, waits or is refused | Code |
| The count, the offer threshold, grants and scopes | Code |
| Checking a label exists, limits, the stale check on approval | Code |
| Writing an action's summary, and the one-line mention | Code |
| What to propose, and the wording of a comment, an issue or a draft that Josh asked to be changed | The model, in the reply she is already making |
| Judging that it is worth offering to stop asking | Code decides when; the model says it |

No new kind of model call.

### Later: merging

Merging is not built here, but the design is shaped for it. It is its own action type. A merge is only as safe as what the repo does after it (some of Josh's repos deploy to staging on merge, some to production, some aren't deployed at all), so it can only be granted per repo, is never offered after a count, and is only granted when Josh asks for it. Phase 5 makes that possible by scoping grants to a repo and by letting an action type say it can never be offered. When merging arrives, `vision.md` changes: it now says Donna never merges.

### Deployment and instructions

- **`github-app.md`:** a step to change the App's permissions (Issues, and Pull requests if needed, to read and write), and a step per account to approve GitHub's email. `donna:github --status` shows whether each installation has write access, as GitHub reports it.
- **`verify-setup.md`:** an Actions section (a comment proposed, approved once, appearing on GitHub; the same declined; a changed draft replaced; ten approvals and the offer; a grant by tap; trust taken back; `/decline`; a public repo that still asks; the log in the database).
- **`operating.md`:** how to read the log, with queries for what she did today and what is waiting, and that the log is never pruned.
- **No new environment variables.** The threshold is `donna.actions.trust_after` in `config/donna.php`.
- The build PR's "Before deploying" lists these in order.

### Docs this changes

Updated in the build PR:

- **`vision.md`:** Graduated Autonomy: trust is earned per action type and per repo after ten unedited approvals; granting needs a tap, taking back doesn't; everything is logged and reported on request, with a line after a trusted write. Code Work's merge rule when merging arrives.
- **`domain.md`:** Action, Action Type and Trust Grant as built; the invariant "every Action Donna takes on her own is reported" becomes "recorded, and reported when Josh asks"; loosening needs a tap and tightening doesn't. Taking trust back resets the count.
- **`phases.md`:** Phase 5 rewritten to match this doc. Phase 6 gains Orc's labels. *(Done with this doc.)*
- **`design.md`:** the approval card.
- **`CLAUDE.md`:** an action outside Donna goes through the action service; a tool must be classified.
- **`phase-4.md`:** the line saying Phase 5 "adds write permissions".

### Testing

Protect the stories and invariants, not coverage:

- **Nothing is posted without a tap:** through the reply job with the model faked, a proposed comment leaves a `pending` action and sends GitHub nothing. Approving runs the stored payload once, and a second tap runs nothing.
- **An approval is its payload:** a changed draft replaces the old action, and approving the old one is refused.
- **The model can't approve:** none of her tools can.
- **Trust:** ten unedited approvals make her offer, once. A decline or a changed draft resets the count. A grant needs a tap. After it, the same call runs at once, `autonomous`, with the one-line mention, and only in that repo. Another repo doesn't inherit. A revoke is immediate and loosening needs a card.
- **Taking trust back resets the count:** after a revoke she doesn't offer again until ten new unedited approvals, and giving trust back needs only a tap. Naming a project or an account revokes the repos in it now and not ones added later.
- **Public repos:** a comment and an issue still wait for a tap in a public repo that holds a grant, and a label doesn't. A repo that becomes public stops running them silently.
- **Sent at most once:** a timeout, or a crash after the call starts, leaves the row `failed` ("unknown"), and a second tap sends nothing.
- **`/decline`** declines every pending action and changes nothing else.
- **`read_outside_text`** is set on an action from a reply that read GitHub text.
- **Stale and failed:** a deleted target, a missing permission, a label that doesn't exist and a 422 each fail with a plain reason and no stack trace.
- **Limits:** the 20-pending cap; a label that doesn't exist is refused before anything is proposed.
- **The log:** each existing tool that changes something writes one action with a summary, and a refused or no-op call writes none, as a dataset. A tool nobody classified fails a test. A retried reply doesn't repeat an action. `memory.forget` logs ids only.
- **Labels:** one outside Orc's set, one missing from the repo, and an empty set (Orc hasn't published one) are each refused with a plain reason before anything is proposed. The set is read from a synced copy of Orc's README (a unit test of `Orc`).
- **Mentions:** a comment or issue with an `@mention` waits for a tap even under a grant, and one without it doesn't. An email address, and an `@name` in backticks, aren't mentions. A dataset.
- **Forgetting:** `forget_fact` runs at once in an ordinary reply, and waits for a tap when the reply read GitHub text.
- **Credentials** never appear in an action.
- **After a write,** her own copy has the comment, issue or label without waiting for a webhook, and a late, older webhook doesn't undo it. After a label change the issue is fetched again.
- **Web:** the card's states in Vitest. Playwright with a mocked API: approve, decline, and a changed draft.
- No real GitHub: every call is faked.

### Risks to check early

1. **Which GitHub permission covers comments and labels on pull requests** (the docs say Issues write is enough for comments), and that an installation keeps working read-only until its owner approves the change. Josh checks both when changing the App.
2. **The existing tools.** About twenty-five tools change; each must keep its behaviour. The existing tests are the guard; run them after each group.
3. **A retried reply.** A reply that fails after a tap-less action and is retried must not repeat it. Test it through the real job.
4. **Knowing that a reply read outside text.** `memory.forget`'s guard needs it. GitHub text is known (her memory block, a GitHub tool that ran in the reply, or a `recall` that returned synced text). A web page is known too: the SDK reports a step's provider tool calls before that step's own tools run, so a search or a fetch marks the reply before `forget_fact` can run in it. *Checked in the SDK's source (`laravel/ai` 1.4.2); not verified against the live API* that Anthropic names them `web_search` and `web_fetch` in what it returns.
5. **Her context.** The pending list and the grants add lines to every memory block; keep them short.

### What changed while building

Small things the build added or changed, each for a reason found in the code. The sections above already say the same; this is the list in one place.

- **`trust_grants` keeps history.** A grant that is declined or taken back stays as a row, and a new offer or grant is a new one; a partial unique index keeps at most one live (offered or granted) row per type and repo. The latest `revoked_at` among a repo's rows is where its count starts again.
- **The count and the offer are two questions.** "How many in a row" starts again at the last revoke, a decline or a replaced draft, and is what the trust card shows ("10 of 10"). Whether to offer also starts again at the last offer, so an offer he ignored isn't repeated until ten more.
- **What counts.** Only an action approved by a tap exactly as first proposed. The new draft that replaced an old one doesn't count, even when approved. One that failed neither counts nor starts the count again: it says nothing about her judgment. What ran under trust needed no approval and is left out.
- **The one-line mention is appended by code.** After a write under trust, the reply's text ends with a line written from the log ("Commented on fibermade-app #42. View on GitHub"), so it is there whatever the model said. The tool tells her not to say it again.
- **A proposal identical to one already waiting isn't made twice.** `payload_hash` is what finds it: the same words for the same target return the card that is already there.
- **A reply that fails for good takes its cards with it.** They are closed as `failed`, not declined, so they don't sit unseen under a reply that was never written, don't count against the 20, and don't touch the trust count.
- **`forget_fact` goes through the same path as everything else.** It is proposed; the service runs it at once or leaves it waiting. Its card shows the fact's words, read from the fact while it waits and never copied into the action.
- **Write access is checked with GitHub once before she says no.** What is stored is as of the last hourly catch-up (or GitHub's `new_permissions_accepted` webhook), so before refusing she asks GitHub for that installation, and stores what it says.
- **The catch-up settles stuck actions first, and whether or not GitHub is connected,** since a trust grant or a forgotten fact can be cut off too.
- **`character.decide` joined `memory.forget`'s tier,** found in review: approving a character change after reading outside text waits for a tap. The table above says so.
- **An unclear outcome is data, not only words.** `result.outcome` is `unknown` when a write was sent and nobody knows whether it happened (a lost answer, a 5xx, a label change that went through in part), and `abandoned` when the reply a card belonged to failed for good. The first decides what the card says and what may run again without a tap; the second keeps a dead card from reappearing when the reply is tried again.
- **A write tried under trust that fails has no card, so it gets a line.** The reply ends "Tried without asking, and it failed: …", written by code. A reply that fails for good still shows what she had already posted (`did` on the message).
- **Approvals are session-only, there is a per-reply ceiling under trust, and `replaces` must name a card about the same issue.** All three found in review; the sections above say so.
- **Every change of an action's state is also one line in the server's log** (`storage/logs/laravel.log`): its summary, never its payload.
- **The mention check parses the markdown.** What counts as code is decided the way GitHub decides it, by a CommonMark parse (the framework's own), with raw HTML and footnotes read as text. A pattern-based version let a mention hide in text that only looked like code.
- **The retry rule moved from file versions to actions.** `ReplyAttempt` now reads the reply's actions; `file_versions.operation_hash` is still written and no longer read.
- **`update_project` no longer fails on a project with no owner.** Wrapping each tool's change in a transaction with its log entry showed that the tool saved, then threw while wording its answer. It now saves and answers.
- **The write fixtures are not recordings.** As in Phase 4, the build could not reach GitHub, so the answers to a created comment, a created issue and a label change are written to GitHub's documented shapes.
- **Five tools say "nothing changed" where they used to say "updated".** `save_person`, `update_project`, `rename_file`, `link_file` and `link_repository`, when the call changes nothing; nothing is logged for it.
- **Embeddings are asked for inside the tool's transaction.** A tool's change and its log entry are one transaction, so a fact's embedding (and the cost row for it) is now inside it too. If the change then fails, that cost row rolls back with it. Accepted: the log never disagreeing with what happened matters more than a rare lost cost row.

### Open questions

None. Settled with Josh on 2026-11-29: labels come as a named set from Orc, applied only when they exist in the repo; `forget_fact` asks first when the reply read GitHub text or a web page; a trusted comment that `@mentions` someone still asks. Settled on 2026-11-30: trust is per repo, ten each; public repos never run comments or issues silently; after a decline she is told what was declined and uses judgment, with no hash check.
