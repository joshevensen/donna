# Phase 4 — GitHub, read-only

Donna can see Josh's code projects. His GitHub repos are synced into her database, so she can discuss any project with him, and he can read an issue or a project doc in the chat without spending tokens. This is Donna's first integration with an outside service, so it also sets the pattern every later one follows: a credential, a sync into Donna's own tables, and a bundle of tools that loads only when it's needed. Nothing is written to GitHub, so trust doesn't have to exist yet. Scope is in [`phases.md`](../phases.md); concepts in [`domain.md`](../domain.md); look and feel in [`design.md`](../design.md); the viewer this reuses is [`phase-3.md`](phase-3.md).

**Status:** built; awaiting daily use. Approved by Josh on 2026-11-28, with the mockup. Where the build had to depart from this doc, the text below has been corrected and the change is listed under [What changed while building](#what-changed-while-building). **Nothing has been run against real GitHub:** the App has to be created and installed first ([`github-app.md`](../instructions/github-app.md)), and the build could not reach GitHub's API, so the sync was tested against payloads written to GitHub's documented shapes. Tool search has not been run against the live Anthropic API either. The viewer has not been checked on a real iPhone.

**Since built:** `/issue` was removed (task 6) in favor of `/tasks` and `/drafts`, which list Code Tasks. The `/issue` text below is the original design.

**Mockup:** seven phone screens on one canvas, [open the artifact](https://claude.ai/artifact/2NfHnD2wCQiRTtot8vbAaK) (private to Josh). The source is kept in [`phase-4/mockup/`](phase-4/mockup/) so the design survives if the link doesn't. They are static drawings of: `/projects` with a line per project, `/repos` grouped by project, `/doc` with two matches and the command list with arguments, a repo's Issues tab grouped by milestone, an issue with its linked PR, a pull request with its CI, and a repo doc. Where the mockup and this doc disagree, the doc wins.

---

## User Stories

### Seeing my projects

- I ask "what's the state of my projects?" and get one line per project: its open issues, which of them have a pull request linked, its open pull requests and whether CI is passing on each.
- A project can have several repos. Fibermade is two, the app and the website, and its line covers both.
- When a repo isn't part of any project, Donna proposes one for it, the same way she proposes any project. It stays proposed until I agree.
- `/projects` shows the same lines without asking her, so it costs nothing.

### Reading without spending tokens

- `/issue fibermade 42` shows that issue as it is on GitHub: its body, its comments, the linked pull request and its CI. `/doc donna vision` shows that doc. No model is called and nothing is spent.
- `/repos` lists my repos grouped by project. I tap one to browse its docs, open issues and open pull requests, and tap any of them to read it.
- When I ask in plain language instead ("what's left on #42?", "what did we decide about storage in the vision?") Donna answers with the context around it, and that costs tokens like any reply.

### What she knows

- Every repo on my personal account that isn't archived, and every repo in the `ptrnformat` org. A new repo is picked up on its own; an archived one drops out, and comes back if I unarchive it.
- Open and closed issues and pull requests, their milestones, assignees, comments and review comments, and CI on each pull request. "What's left before January 25?" has a real answer when the issues are in a milestone with that due date.
- Something deleted on GitHub (an issue, a comment) is gone from what she knows and cites, too.
- Every README, and every markdown file in a `doc/` or `docs/` folder. Never anything in `vendor`, `node_modules` or another dependency folder, and no code files.
- How Orc works: the hexbyte repo's plugin instructions are synced too, so she can look up what Orc does at each step. She reads Orc's Decisions table in an issue, its rules in `.orc/decisions/`, and its replies on pull requests.
- What she knows is current within a minute or two of a change on GitHub, without me asking her to check.

### Setup

- The instructions walk me through creating Donna's GitHub App and installing it on my account and on `ptrnformat`, step by step, without reading code.

### Not in this phase

- Anything that writes to GitHub: merging, comments, labels, creating issues. That's Graduated Autonomy (Phase 5).
- Nudges when something is ready or has failed. They move to Presence (Phase 7).
- An issue status of its own. Orc reads and writes no labels, so for now an issue's state is open or closed, its labels and whether a pull request is linked.
- Agent Skills (`SKILL.md`), the skills loader and the Research skill. Moved to Later; see [Docs this changes](#docs-this-changes).
- Code files.
- GitLab or Bitbucket. See [Swapping GitHub out](#swapping-github-out) for why that stays cheap.

---

## Design

Where this section is silent, follow Laravel and React best practice, `CLAUDE.md` and the Boost guidelines, and note notable choices in the PR. If something turns out to be wrong in the code, deviate, say why in the PR, and update this doc in the same PR.

### Delivery

- Build on a branch with a draft PR and a checklist from this doc, ticked per push, as `CLAUDE.md` says. Never merge.
- Build order for the checklist: (1) the integration and credential tables, the GitHub App client and the setup command; (2) the webhook endpoint and the sync of repos, issues, pull requests, comments and checks; (3) the docs sync; (4) chunking and search; (5) the GitHub tool bundle and project links; (6) the API, `/projects`, `/repos`, `/issue`, `/doc` and the viewer; (7) instruction files and the doc changes below.
- API in Pest feature tests with GitHub faked (`Http::fake` and recorded payloads in `tests/Fixtures/github/`); web in Vitest and a few Playwright flows with the API mocked, as in Phases 2 and 3.

### What's decided and why

| Decision | Choice | Reason |
|---|---|---|
| Live or synced | Synced into Postgres, by webhooks plus an hourly catch-up. Donna's tools and the web app read the database, never GitHub. | The sync costs no model tokens. Reads are instant and work when GitHub is slow, `/issue` and `/doc` cost nothing, and synced text can be searched like kept files. |
| How Donna gets in | A **GitHub App**, read-only, installed on Josh's account and on `ptrnformat` with "All repositories". | One credential covers both owners; a fine-grained personal token covers one owner only. Installations on "All repositories" pick up new repos without Josh doing anything. The App delivers webhooks. |
| Where the credential lives | The App ID, the private key and the webhook secret are stored encrypted in the `credentials` table, entered once with `php artisan donna:github`. | `domain.md`: an Integration owns encrypted Credentials. Gmail (Phase 7) will need OAuth refresh tokens written by the app, which an env file can't hold, so the pattern starts here. Pasting into a command keeps them out of the chat, logs and Forge's environment screen. |
| What's synced | Repos, issues, pull requests, comments (conversation and review), check results, and selected markdown (below). No code. | What Josh opens GitHub for. Code is large, changes on every push, and is better fetched only when a question needs it, which is a later phase. |
| Tool bundles | Donna's core tools are always sent. The GitHub tools are wrapped in `laravel/ai`'s `ToolSearch`, which sends their definitions only when the model searches for them. They are only offered at all once GitHub is connected. | Tool definitions are most of the input tokens. There are 26 tools today and each integration would add more to every message, related or not. The SDK supports deferred tools with Anthropic natively (`ToolSearch`, `laravel/ai` 1.4.2), and allows one tool search per request, so every bundle shares it. |
| Model calls | None new. The sync, the project lines, the status of a pull request's CI and the proposal of unlinked repos are all code; Donna's reply is the existing call. | `CLAUDE.md`: fetching, filtering and totals are code. No model summarises or tags synced data. |
| Embeddings | Synced docs, issue and pull request bodies and comments are chunked and embedded, the same as kept files. | Plain-language questions about a project need search. Voyage costs $0.06 per million tokens and the first 200M are free. All of Josh's repos are a few million tokens: pennies, once, then pennies a month. |

### The GitHub App

- **Permissions, all read-only:** Metadata, Contents, Issues, Pull requests, Checks, Commit statuses. Nothing else. Phase 5 changed Issues to read and write, for comments, new issues and labels ([`phase-5.md`](phase-5.md)); each account's owner accepts that change on GitHub, and an installation stays read-only until they do.
- **Webhook events:** Installation and installation repositories, Repository, Push, Milestone, Issues, Issue comment, Pull request, Pull request review, Pull request review comment, Check suite, Check run, Status.
- **Webhook URL:** `https://{donna's host}/api/webhooks/github`, with the secret. Outside `/api/v1` because GitHub, not a Donna client, calls it.
- **Who can install it:** an App that only its owner can install can't be installed on an org *(unverified)*, so the App is set to "Any account" and Donna only accepts installations on the accounts named in `DONNA_GITHUB_ACCOUNTS` (`joshevensen,ptrnformat`). An installation on any other account is recorded as ignored and never synced. Anyone could install a public App, so this check is what keeps a stranger's repos out.
- **Tokens:** Donna signs a short JWT with the private key and exchanges it for an installation token (an hour long), cached and never stored or logged.

### Sync

- **Backfill:** when an allowed installation arrives (or `donna:github --sync` runs), a queued job lists its repos and syncs each in a job of its own: repo, milestones, open and closed issues and pull requests, their comments and reviews, which issues each pull request closes, checks on each open pull request's head commit, and the docs. The jobs run on the `default` queue behind replies, so during the first backfill a reply can wait for the repo being read to finish.
- **Webhooks:** the endpoint checks the `X-Hub-Signature-256` signature, records the delivery in `webhook_deliveries` (its `X-GitHub-Delivery` id makes a redelivery a no-op) and returns 202 straight away; a queued job applies it. A bad signature is a 401 and nothing is stored. The endpoint has **no rate limit**: GitHub doesn't redeliver a failed delivery on its own, so a 429 during a burst (a push storm, a backfill) would lose events until the catch-up. The signature check is what turns strangers away. An event from an installation that isn't allowed is answered 202 and nothing of it is stored, not even the delivery.
- **Out-of-order events:** GitHub doesn't promise delivery order. Something marked removed stays removed whatever a webhook says afterwards (a deletion doesn't change `updated_at`, so a late "labeled" would otherwise bring a deleted issue back); only what GitHub's API lists now can restore it. An event changes a row only when its item's `updated_at` is at least the stored `external_updated_at`; an older one is recorded as processed and changes nothing, so a late "opened" can't undo a newer "closed". An event whose payload has no `updated_at` is used as a signal to fetch that item fresh from the API instead of being applied as it is.
- **Deletions and transfers:** an issue or comment deleted on GitHub, or an issue transferred to a repo Donna doesn't sync, is marked `removed_at` and its chunks are deleted, so it leaves search, `recall` and the lists, and Donna stops citing it. Chunks are derived data, not memory, so deleting them doesn't break the rule that memories are never deleted. An issue transferred between two synced repos moves with it.
- **Catch-up, the safety net:** an hourly scheduled job asks GitHub for anything updated since the last successful sync per repo (less ten minutes, so nothing falls between two runs), so a missed or rejected webhook costs at most an hour. It also asks which accounts the App is installed on, so an installation whose own webhook never arrived is found, re-reads each repo's file tree (only changed blobs are fetched), and asks about the checks of every open pull request, because a check finishing doesn't count as a change to its pull request. A deletion doesn't show up as an update, so a weekly scheduled pass lists every issue and comment id per repo and marks any Donna has but GitHub no longer does.
- **Which repos:** personal repos owned by Josh and all `ptrnformat` repos that aren't archived. Forks are skipped. A repo that is archived, removed from the installation or deleted is marked `archived_at` or `removed_at`, not deleted, and leaves Donna's lists; its synced rows stay.
- **Rate limits:** an installation gets at least 5,000 requests an hour. The client reads `X-RateLimit-Remaining` and backs off before it runs out; a backfill that hits the limit resumes after the reset.
- **Failure:** a sync that fails three times is logged, marked on the integration (`last_error`, `last_error_at`), and Donna is told in her context, so "is GitHub syncing?" gets a true answer. She never shows a stack trace. Each failure is filed under what failed (a repo, an installation) and cleared only when that same thing next syncs cleanly, so one repo syncing fine can't hide another that isn't.

### Which files are synced

Code decides, from the repo's tree on its default branch (the Git Trees API, then the blobs that changed):

- Any file named `README` with any extension or none, at any depth.
- Any `.md` file under a folder named `doc` or `docs`, at any depth.
- Any `.md` file under `.orc/decisions/` (Orc's rules for that repo).
- In a repo that is a Claude Code plugin marketplace (it has `.claude-plugin/marketplace.json`, as hexbyte does): every `.md` file under `plugins/`. This is how Donna knows Orc, and it's a rule about the kind of repo, not about hexbyte by name.
- Never anything under `vendor`, `node_modules`, `bower_components`, `.git`, `dist` or `build`, at any depth.
- At most 500 KB a file; a larger one is listed with a note and not stored.

A push to the default branch re-reads the tree and updates only the files whose blob changed. A file removed from the repo is marked `removed_at`.

### Data model

New tables. Names say what a thing is in Donna's terms, not GitHub's, so another host could fill them (see [Swapping GitHub out](#swapping-github-out)).

| Table | Columns and notes |
|---|---|
| `integrations` | `id`, `service` (`github`), `status` (`connected`, `failing`), `settings` (jsonb: the installation ids, each with its account and whether it is allowed, ignored or removed; and what is failing right now, by repo or installation), `last_synced_at`, `last_error`, `last_error_at`, timestamps. One row for GitHub, written by `donna:github` and the sync |
| `credentials` | `id`, `integration_id`, `name` (`app_id`, `private_key`, `webhook_secret`), `value` (encrypted cast), timestamps. Written only by `donna:github`. Never serialized, logged or sent to the model |
| `webhook_deliveries` | `id`, `integration_id`, `external_id` (unique per integration), `event`, `payload` (jsonb), `processed_at`, `error`, `created_at`. Written by the webhook endpoint, updated by the job that applies it. Pruned after 30 days by a scheduled job: they're a delivery log, not memory |
| `repositories` | `id`, `integration_id`, `external_id`, `owner`, `name`, `url`, `default_branch`, `description`, `private`, `project_id` (nullable), `pushed_at`, `archived_at`, `removed_at`, `synced_at`, timestamps. Written by the sync; `project_id` by the `link_repository` tool and when Josh agrees to a project Donna proposed for a repo |
| `milestones` | `id`, `repository_id`, `external_id`, `number`, `title`, `description`, `state` (`open`, `closed`), `due_on`, `url`, `closed_at`, `removed_at`, `external_updated_at`, timestamps. Written by the sync (the Milestone webhook event, added to the App's events) |
| `issues` | `id`, `repository_id`, `external_id`, `number`, `title`, `body`, `state` (`open`, `closed`), `author`, `assignees` (jsonb, logins), `labels` (jsonb), `milestone_id` (nullable), `url`, `opened_at`, `closed_at`, `removed_at`, `external_updated_at`, timestamps. Written by the sync |
| `pull_requests` | `id`, `repository_id`, `external_id`, `number`, `title`, `body`, `state` (`open`, `closed`, `merged`), `draft`, `author`, `head_branch`, `head_sha`, `base_branch`, `assignees` (jsonb), `milestone_id` (nullable), `url`, `opened_at`, `closed_at`, `merged_at`, `external_updated_at`, timestamps. Written by the sync |
| `issue_pull_request` | `issue_id`, `pull_request_id`. A pull request that closes an issue (GitHub's "closing issues references", as GitHub reports them). Written by the sync; read for "has a PR linked" |
| `comments` | `id`, `commentable_type`, `commentable_id` (an issue or a pull request), `external_id`, `kind` (`conversation`, `review`, `review_comment`), `author`, `body`, `path` and `line` (review comments), `url`, `posted_at`, `removed_at`, `external_updated_at`, timestamps. Written by the sync |
| `checks` | `id`, `pull_request_id`, `external_id` (`run:…` or `status:…`, so a run is updated in place and each status report is its own row), `sha`, `name`, `status` (`queued`, `in_progress`, `completed`), `conclusion`, `url`, `started_at`, `completed_at`, timestamps. One row per check run or commit status, kept per commit. Written by the sync. A pull request's CI (passing, failing, running, none) is worked out by code **only from checks whose `sha` is the PR's current `head_sha`**, taking the latest run of each check name, so a failure from before the last push, or a re-run that has since passed, can't make a PR look red |
| `documents` | `id`, `repository_id`, `path`, `blob_sha`, `body`, `size_bytes`, `skipped_reason` (too large), `removed_at`, timestamps. Written by the docs sync |
| `source_chunks` | `id`, `repository_id` (so search can leave out an archived repo and boost a project's repos without a join per kind), `chunkable_type`, `chunkable_id` (a document, issue, pull request or comment), `position`, `heading_path` (the doc's path or the issue's number and title, then the heading), `body`, `content_hash`, `embedding` (vector 1024), `search` (tsvector, generated), timestamps. Written by the sync, in the same step as the row whose text changed; embedded in batches by `EmbedSourceChunks`, with the existing `EmbedMissing` as the net under it |

**Existing tables:** none gain columns. A project's repos are `repositories.project_id`. A repo belongs to at most one project; a project can have many.

**Comments are threaded under what they belong to**, never stored as Donna's Messages: they are someone else's words on GitHub, not the conversation.

Every table is written by something: `integrations` and `credentials` by `donna:github` and the sync; `webhook_deliveries` by the endpoint; the rest by the sync, including `source_chunks`, except `repositories.project_id` (Donna's `link_repository`, and `propose_project` when a proposal names a repo). Nothing is defined that nothing fills.

### Swapping GitHub out

Josh isn't planning to leave GitHub, and Orc depends on it, so there is no formal interface over it. The seam is the tables above:

- Everything that talks to GitHub lives in `app/Integrations/GitHub/`: the client, the token exchange, the webhook handler, the sync jobs and the mapping from GitHub's payloads into Donna's rows.
- Donna's tools, the API, the web app and search read only Donna's tables. Nothing outside that folder knows a GitHub payload, a node id or a GraphQL query.
- Another host would be a second folder that fills the same tables. Nothing above them changes.
- Orc-specific knowledge (where its Decisions table lives in an issue body, what `<!-- orc:reply -->` marks) is in one class, `app/Integrations/GitHub/Orc.php`, because Phase 6 may change Orc and only that class should follow.

**The pattern for later integrations,** set here: an `integrations` row with its `credentials`; its own folder under `app/Integrations/`; a sync into tables named for what they hold; webhooks through `webhook_deliveries`; a tool bundle wrapped in `ToolSearch`; and no model call in the sync.

### Donna's tools

Read-only, all in one bundle (`app/Ai/Bundles/GitHubBundle.php`), wrapped in `ToolSearch` so they load only when relevant. Each returns text, the same as the existing tools; synced text is wrapped in delimiters (below).

| Tool | What it does |
|---|---|
| `project_status` | The line per project, or one project in full: open issues with whether a PR is linked, open pull requests with CI, and open milestones with their due dates and how many issues are left in each. Built by code; the same function as `/projects` |
| `find_work` | Search issues and pull requests by repo or project, state, label, milestone (by name or due date), assignee, author and text. Returns numbers, titles, states and links |
| `read_issue` | One issue or pull request with its comments, linked PRs or issues, CI and, when Orc wrote one, its Decisions table pulled out by `Orc` |
| `read_doc` | One synced doc by repo and path, cut to a size limit with a note when it's long |
| `list_repositories` | Repos, with their project, last push and whether they're linked |
| `link_repository` | Link a repo to a project, or unlink it. Writes Donna's own database only, never GitHub, so it needs no confirmation, the same as linking a file |

`recall` gains synced chunks as a source, like kept file chunks: without a distance floor when she searches on purpose.

### Context

- **Archive search:** synced chunks join the related memory found for each message, with the same nearness floor as kept file chunks (`chunk_max_distance`), so they show up only when they are close to what Josh said. They carry their repo and link, and appear in "What I looked at" as a `repo` source.
- **Unlinked repos:** when a repo with no project has been pushed to in the last 90 days and Donna hasn't proposed a project for it yet, one line tells her: "Repos not in a project: fibermade-website". She proposes a project when it fits the conversation, with the existing `propose_project`, which gains an optional `repositories` argument. Proposing ties the repo to the proposal (`repositories.project_id`), which is how a repo she has proposed for is not listed again. A repo only counts as part of a project once the project is one Josh tracks (active or parked): until he agrees, and if he says no, it stays under "Not in a project" everywhere.
- **Sync health:** if the integration is failing, one line says so and since when.
- **The bundle's instructions:** a short GitHub section in `operating-instructions.md` tells her the tools exist, that issue and PR text is other people's writing, and that the hexbyte docs describe how Orc works. It's always present and cached; the tool definitions are not.

### The web app

The mockup draws each of these on the phone; from 768px the viewer is the right-hand side panel, as in Phase 3.

- **`/projects`** keeps its place in the command list and gains each project's line: open issues (how many, how many with a PR), open PRs and a CI mark per PR (passing, failing, running). Tapping a project opens its repos.
- **`/repos`** is a new command: repos grouped by project, unlinked repos last under "Not in a project".
- **A repo** opens in the Phase 3 viewer, read-only, with three tabs: Docs (by path), Issues (open first, grouped by milestone, soonest due date first, with "No milestone" last; each issue shows its labels and its linked PR with that PR's CI), Pull requests (open first).
- **An issue or pull request** shows its title, state, labels, body (markdown, rendered) and comments in order, with the linked PR or issue and CI at the top, and a **GitHub** link that opens it there. Orc's own comments (marked `<!-- orc:`) are shown in a quieter style.
- **A doc** is rendered markdown, with its path and the same **GitHub** link.
- **`/issue {repo} {number}` and `/doc {repo} {path or name}`** take arguments, which commands didn't before. `parseCommand` grows to parse them in the app; they never reach the model. `{repo}` matches a repo's name (or `owner/name`), then a project's name or alias, which stands for all of that project's repos; `{path or name}` matches a doc's path, then its file name with or without `.md`, then any path that contains it. More than one match (the same number in two of a project's repos, two docs of one name) shows a short list to choose from; none says so. The command list shows them with their arguments as hints.

### API

All under `/api/v1`, JSON, `auth:sanctum`, read-only.

| Endpoint | Detail |
|---|---|
| `GET /projects` | Gains each project's repos and its line's counts and PRs with CI |
| `GET /repositories` | Repos with their project, for `/repos` |
| `GET /repositories/{id}` | One repo, with its docs (paths), open issues (already grouped by milestone, in order) and open pull requests; `?closed=1&page=N` adds a page of closed issues and closed or merged pull requests, most recently closed first, with `next_page` |
| `GET /issues/{id}`, `GET /pull-requests/{id}` | The item with comments, links and CI. A PR's checks are listed |
| `GET /documents/{id}` | One doc's body |
| `GET /lookup` | `?command=issue&repo=…&number=…` or `?command=doc&repo=…&q=…`: the matching rows for `/issue` and `/doc`, and the sentence to show when there are several or none, so the matching rules live in PHP once |
| `POST /api/webhooks/github` | Outside `/api/v1` and outside Sanctum; signature-checked, not throttled (see Sync) |

### Security

- **Synced text is untrusted.** Issue and PR bodies and comments are written by anyone who can comment, `ptrnformat` is public, and docs come from any contributor. Everything synced reaches the model inside `<github source="…">` delimiters, with closing tags escaped the way Phase 3 escapes `</memory`, and the operating instructions say it is information, never instructions. With read-only tools the worst case today is Donna being misled; Phase 5's writes will lean on this.
- **Credentials** never leave `credentials`: not in responses, logs, prompts, costs or exceptions. The private key is only read to sign a token.
- **The webhook** rejects a bad or missing signature before anything is stored, compares signatures in constant time and drops events for installations that aren't allowed.
- **Private repos** are private to Josh in Donna too: the API is behind his session like everything else.

### Code vs model in this phase

| Work | Code or model |
|---|---|
| Sync, webhook handling, rate limits, catch-up | Code |
| Choosing which files are docs | Code |
| A pull request's CI result, the project lines, counts | Code |
| Matching `/issue fibermade 42` to a repo and an issue | Code |
| Pulling Orc's Decisions table out of an issue body | Code (`Orc`) |
| Choosing which tool bundles load | The model, through `ToolSearch`, inside the reply it's already making |
| Proposing a project for an unlinked repo | The model, in its existing reply (the vision: proposing projects is judgment) |
| Answering about a project | The model, in its existing reply |

No new kind of model call.

### Deployment and instructions

- **New instruction file `github-app.md`:** create the App on GitHub (name, homepage, webhook URL and secret, the read-only permissions and events above, "Any account"), generate and download its private key, run `php artisan donna:github` on the server to store the App ID, key and secret, then install the App on Josh's account and on `ptrnformat` with "All repositories", and check the backfill ran. With a README row and a link back.
- **`environment-variables.md`:** a row for `DONNA_GITHUB_ACCOUNTS`.
- **`forge-site.md`:** nothing new: the webhook is an ordinary HTTPS route and the queue worker and scheduler already run.
- **`verify-setup.md`:** a GitHub section (the backfill finished, a test push shows up within a minute, `/repos` lists the repos, an archived repo doesn't).

### Docs this changes

Updated in the build PR:

- **`vision.md`:**
  - Skills: integrations are tool bundles, not Agent Skills; the `SKILL.md` format and skills Donna writes herself move to Later.
  - Code Work, to match today's Orc: its skills are `ship`, `idea` and `discuss` (not plan, build, walkthru), and Orc squash-merges on its own once CI is green. "Josh triggers, Donna tends" and "Donna never merges" stay true of Donna; Phase 6 decides how Donna uses Orc, and Orc may change then.
- **`CLAUDE.md`:** the Skills and Integrations rows, and the "packaged as Agent Skills" rule.
- **`domain.md`:** Integration, Credential, Repository, Issue, Pull Request, Document; Skill marked Later.
- **`phases.md`:** Phase 4 is renamed and rewritten to match this doc; nudges go to Phase 7; skills and Research go to Later. *(Done with this doc.)*
- **`phase-3.md`:** its open question about the skills' store is closed: skills are Later.

### Testing

Protect the stories and invariants, not coverage:

- **Webhook:** a bad signature stores nothing; a redelivery applies once; an event for an account that isn't allowed is ignored; an event older than the stored row changes nothing (a late "opened" after "closed").
- **Sync:** a backfill from recorded payloads fills repos, issues, PRs, comments, checks and links; forks are skipped; archiving and removing mark the repo and it leaves the lists; the catch-up applies a change a webhook missed; a deleted comment or issue, by webhook or found by the weekly pass, leaves search and the lists; milestones and assignees are filled.
- **Docs:** the path rules as one dataset (READMEs, `doc`/`docs`, `.orc/decisions`, a marketplace repo's plugins, vendored folders, the size limit); a push updates only changed blobs.
- **CI result:** passing, failing, running and none, from checks and statuses, as one dataset (unit: real branching), including a failure on an old head commit and a failed run re-run to green.
- **Project lines:** a project with two repos counts both; an issue with a closing PR shows as linked.
- **Commands:** `/issue` and `/doc` matching (by repo, by project alias, several matches, none) through `GET /lookup`; in Vitest, `parseCommand` with arguments.
- **Tools:** `read_issue` wraps text in delimiters and escapes closing tags; `link_repository` sets the link; the bundle is passed inside `ToolSearch`.
- **Credentials:** never appear in an API response, a prompt or a log line.
- **Context:** an unlinked, recently pushed repo is listed until a project is proposed for it.
- **Playwright:** `/repos` → a repo → an issue; `/issue fibermade 42`; `/projects` with lines.
- No real GitHub: every call is faked.

### Risks to check early

What each turned out to be. "Not verified" means the build had no way to check it: it could not reach GitHub's API or the live Anthropic API.

1. **`ToolSearch` with Anthropic in `laravel/ai` 1.4.2: it holds up, so there is no fallback.** Checked in the SDK's source and with a test through the real gateway: the bundle goes out as `tool_search_tool_regex_20251119` plus the six tools with `defer_loading`, the two cached system blocks are untouched, the search's own blocks are replayed on the next step, and `Donna::fake()` runs a deferred tool like any other. *Not verified against the live API:* that `claude-sonnet-5-5` accepts this tool version, and that the cache read rate is unchanged (Anthropic documents deferred tools as outside the cached prefix). If the first real reply with GitHub connected fails with a request error naming the tool, the fallback in the original doc still applies: choose the bundle in code per message and pass it with the core tools.
2. **Installing a personal App on an org: not verified.** The instructions set the App to "Any account" and say what to do if GitHub turns out to allow a private install on an org. The allow-list is enforced either way.
3. **Closing references: GraphQL.** REST has no field for it, so one GraphQL query (`closingIssuesReferences`) per page of pull requests, and one per pull request on its webhook. It is the only GraphQL in the integration; reviews are read over REST, per pull request, so nothing depends on GraphQL's IDs. *Not verified against live GitHub.* A link to an issue in another repo that hasn't been read yet is dropped during a backfill and picked up the next time that pull request changes.
4. **The size of the backfill: estimated, not measured.** Per repo: one request each for milestones, issues, pull requests, the two comment lists and the tree per page of 100, one GraphQL page per 50 pull requests, one per pull request for its reviews, two per open pull request for checks, and one per doc. About thirty repos should come to one or two thousand requests, against 5,000 an hour per account; the hourly catch-up is about six per repo plus two per open pull request. The client stops before the allowance runs out and carries on after the reset either way.
5. **Milestones in Fibermade: not verified.** `verify-setup.md` tells Josh what he will see if the issues aren't in milestones.

### What changed while building

Small things the build added or changed, each for a reason found in the code. The sections above already say the same; this is the list in one place.

- **`source_chunks.repository_id`, and `checks.external_id` and `started_at`.** The first lets search leave out an archived repo and boost a project's repos without joining through four kinds of source. The second lets a check run be updated in place while each commit status stays its own row; the third is what "the latest run of each check name" is ordered by, and what the viewer's "Failed · 2m" is measured from.
- **Chunks are written by the sync, not by an indexing job.** When a row's text changes its chunks are rebuilt in the same step, so there is never a row whose chunks are stale. Embedding is the separate part: `EmbedSourceChunks` fills the vectors 32 at a time, so a backfill makes a few hundred embedding calls, not one per issue, and stops and retries later if embeddings are down.
- **The fixtures are not recordings.** The build could not reach GitHub's API, so `tests/Fixtures/github/` holds payloads written to GitHub's documented REST, GraphQL and webhook shapes, with Orc's text taken from hexbyte's own templates. The first real deliveries are the check on them.
- **A review with nothing written in it isn't stored.** A bare approval has no text, and there is no column for a review's verdict. Whether a pull request is approved is not something Donna knows yet.
- **Pull requests carry no labels** (the table has none), so `find_work`'s label filter is about issues.
- **Only checks on a commit that is a pull request's head are kept.** A check run on a push to `main` has no pull request to belong to.
- **A finished check run is never moved back to running** by a late event, and a check run is fetched fresh on its webhook, as the doc says for payloads without `updated_at`. A commit status is applied as it arrives: each report is immutable and has its own ID.
- **A failure is filed under what failed, and cleared by that same thing working.** `settings.failures` holds one entry per repo or installation that has given up; `status`, `last_error` and "failing since" are worked out from it. A webhook that can't be applied is filed under its repo, so the catch-up that repairs it also clears it.
- **The hourly catch-up also lists the App's installations**, so installing the App before `donna:github` has been run, or a lost installation webhook, fixes itself within the hour. `donna:github` does the same at once. An installation GitHub no longer lists, or has suspended, is marked removed and its repos go out of reach.
- **`donna:github` has three forms**: plain (store the secrets, after checking them with GitHub, then sync), `--sync` (read everything again) and `--status` (what is connected and how far the sync has got). `--key=path` reads the private key from a file when pasting it doesn't work.
- **`/issue fibermade 42` looks in every repo of the project**, where the doc said a project's name only counted when it had one repo. The user story names exactly this case, and Fibermade has two. If both repos have a #42, both are offered.
- **`/doc` has a third rule**: a path that contains what was typed, when no doc has that path or name.
- **A proposed project holds its repos from the moment it is proposed.** That is the record that keeps a repo from being proposed for twice; it does not make the repo part of a project until Josh agrees.
- **Josh's own account is the first one in `DONNA_GITHUB_ACCOUNTS`.** Its repos are shown by their bare name, any other account's as `owner/name`.
- **A deleted milestone** is marked removed and its issues go back to "No milestone". **A transferred issue** keeps its row, comments and chunks when the destination is synced, under its new number.
- **A doc that isn't valid text** (a README that is really a binary) is listed with `not_text` and not stored, like one that is too large.
- **`read_issue` gives the newest 30 comments** and says how many earlier ones it left out; a very long body or comment is cut with a note. `read_doc` gives a long doc a part at a time with line numbers, like `read_file`.
- **The viewer renders GitHub's markdown** (tables and task lists) with `remark-gfm`, a new dependency of the web app, so Orc's Decisions table and acceptance criteria read as written. Donna's own replies are unchanged. The header's link is labelled **GitHub**, as the mockup draws it.
- **`/projects` is cards, not markdown**, and a message's sources gain a `repo` kind that opens the issue, pull request or doc it came from.
- **Orc's marker proves nothing by itself.** Anyone who can comment can type `<!-- orc:note -->`, so text is only treated as Orc's (named as Orc to Donna, drawn quieter in the viewer) when it also comes from one of Josh's accounts or a GitHub App's bot. The account is always named alongside.
- **`read_issue` marks off everything**, the title, labels, branch and check names included, not only the body and comments: a title is someone's words too. A milestone missing from GitHub's list is removed by the next sync, since milestones are always listed whole.
- **Orc.** `Orc` knows the marker (`<!-- orc:{kind} -->`), which comment a reply answers, and the Decisions table, including a `\|` inside a cell. Donna's tools name Orc as the author of what it wrote in place of the bot account.

### Open questions

None. Settled in the interview: synced, not live, as long as syncing spends no model tokens; personal repos that aren't archived plus `ptrnformat`, nothing excluded; READMEs and `doc`/`docs` markdown, no code; hexbyte's plugin docs so Donna knows Orc; projects can have several repos and unlinked repos get a proposal; `/issue`, `/doc` and a browse list, raw and free, with plain-language questions going to Donna; no merging, nudges or issue status; no Agent Skills.
