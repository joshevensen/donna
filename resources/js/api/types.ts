export type Author = 'josh' | 'donna';

export type MessageStatus = 'pending' | 'complete' | 'failed';

export type AppActionType = 'sign_out' | 'sign_out_everywhere' | 'enable_notifications' | 'disable_notifications';

/** Something a reply's context held: a web page she cited or a piece of memory. */
export interface Source {
    type: string;
    label: string;
    url?: string;
    /** Set on a `file` source: tapping it opens that file. */
    file_id?: number;
    /** Set on a `repo` source: tapping it opens that issue, pull request or doc. */
    open?: { type: 'issue' | 'pull_request' | 'document'; id: number };
}

export type FileKind = 'markdown' | 'csv' | 'text' | 'pdf' | 'image' | 'html';

/** What code counted in a file: only the fields that apply to its kind are there. */
export interface FileMeta {
    lines?: number;
    rows?: number;
    pages?: number;
    has_text?: boolean;
    width?: number;
    height?: number;
}

/** A file as lists and uploads return it. */
export interface FileItem {
    id: number;
    name: string;
    kind: FileKind;
    mime: string;
    size_bytes: number;
    /** Kept files are the ones Donna finds on her own; the rest are only for the conversation. */
    kept: boolean;
    deleted: boolean;
    extraction: 'ready' | 'failed';
    extraction_error: string | null;
    meta: FileMeta;
    /** The current version's number; null for an image, which has none. */
    version: number | null;
    /** Who made the current version. */
    last_author: 'josh' | 'donna' | null;
    /** Markdown, and small enough to edit in the viewer. */
    editable: boolean;
    created_at: string;
    updated_at: string;
}

/** The first rows of a CSV, parsed by the server. */
export interface FileTable {
    columns: string[];
    rows: string[][];
    total_rows: number;
}

/** One file with what the viewer shows. */
export interface FileDetail extends FileItem {
    /** Markdown, text and PDF text (pages separated by a form feed); null for CSV and images. */
    body: string | null;
    /** The body was cut for viewing: the file is very large. */
    truncated: boolean;
    table: FileTable | null;
    /** The people, projects and topics the file is linked to. */
    subjects?: { type: 'person' | 'project' | 'topic'; name: string }[];
    /** It belongs to a Code Task (its spec, or one of its attachments): it can't be deleted on its own. Sent with the full file. */
    task: boolean;
}

export type FileRole = 'attached' | 'created' | 'edited' | 'opened';

/** A file as it rides on a message: what Josh attached, or what Donna created, edited or opened. */
export interface MessageFile {
    id: number;
    name: string;
    kind: FileKind;
    role: FileRole;
    kept: boolean;
    deleted: boolean;
    size_bytes: number;
    meta: FileMeta;
    /** What an edit changed, written by code ("Replaced 14 matches of 'Fibermade Co'"). */
    note: string | null;
}

/** A button Donna offered under a reply. The app does it, on a tap. */
export interface AppAction {
    type: AppActionType;
    label: string;
}

export type ApprovalType =
    | 'github.comment'
    | 'github.issue.create'
    | 'github.label'
    | 'trust.grant'
    | 'trust.revoke'
    | 'memory.forget'
    | 'character.decide'
    | 'code_task.ready'
    | 'code_task.go'
    | 'code_task.stop'
    | 'eval.run';

export type ApprovalStatus = 'pending' | 'executing' | 'executed' | 'failed' | 'declined' | 'superseded';

/**
 * Something Donna wants to do outside herself, waiting on a tap or already
 * decided. The card shows exactly what will be done: `text` is the words
 * that will be posted, not a description of them.
 */
export interface Approval {
    id: number;
    type: ApprovalType;
    status: ApprovalStatus;
    /** One line, written by the server: "Comment on fibermade-app #42". */
    summary: string;
    repository: string | null;
    /** The repo is public: comments and issues there always wait for a tap. */
    public: boolean;
    /** The title of the issue or pull request it is about. */
    subject: string | null;
    /** A new issue's title. */
    title: string | null;
    text: string | null;
    labels: { add: string[]; remove: string[] } | null;
    /** What in the text notifies or links someone, which is why it asks even under trust. */
    pings: string[];
    /** For a card that asks to stop asking: what for, and how many were approved as written. */
    trust: { doing: string; approved: number; needed: number } | null;
    /** Where it ended up on GitHub, once done. */
    url: string | null;
    /** Why it failed, in plain words. */
    error: string | null;
    /** It was sent and nobody knows whether it happened: the card must not say it didn't. */
    unknown: boolean;
    /** The earlier draft this one replaced, whose card can no longer be approved. */
    supersedes_id: number | null;
    proposed_at: string;
    decided_at: string | null;
}

export interface Message {
    id: number;
    author: Author;
    body: string;
    /** Donna's reply as the texts it is shown as; one entry for anything Josh wrote. */
    bubbles: string[];
    status: MessageStatus;
    in_reply_to_id: number | null;
    error: string | null;
    sources: Source[];
    actions: AppAction[];
    /** What Josh attached, and what Donna created, edited or opened while replying. */
    files: MessageFile[];
    /** What waits on a tap in this reply, or was decided in it. */
    approvals?: Approval[];
    /** On a reply that failed: what she had already done outside herself, under trust, before it did. */
    did?: string[];
    /** The key the sending device made for it, so that device can recognise it. */
    client_key: string | null;
    /** Sent, or written, while discussion mode was on. */
    discussion: boolean;
    /** Sent or written in eval mode, or an eval run's report: drawn with a border. Never Donna's memory. */
    eval: boolean;
    created_at: string;
}

export interface Me {
    name: string;
    /** Josh's timezone. Dates are shown in it on every device, wherever the device is. */
    timezone: string;
    /** Whether discussion mode is on: Donna talks things through and changes nothing. Kept on the server. */
    discussion: boolean;
    /** Whether eval mode is on: Donna and Josh review her work, and nothing said becomes memory. Kept on the server. */
    eval: boolean;
    push: {
        configured: boolean;
        public_key: string | null;
    };
}

/** What Donna has cost, in dollars as text ("0.42"), today and this month by Josh's clock, and where the month is heading. */
export interface Costs {
    today: string;
    cycle: string;
    /** Month to date ÷ days elapsed × days in the month, worked out by the server. */
    projected: string;
}

export interface MessagePage {
    data: Message[];
    meta: { next_before?: number | null; next_after?: number | null; failed_jobs?: number; costs?: Costs };
}

export type ProjectTier = 'main' | 'secondary' | 'fun';

export type ProjectStatus = 'active' | 'parked' | 'proposed';

/**
 * A project as the Projects list shows it. The owner is someone else's name,
 * or null when it's Josh's. Its card shows the name, the repos (links to
 * GitHub) and how many of its tasks are in flight and still drafts. The
 * summary is in the data, but not on the card.
 */
export interface ProjectSummary {
    id: number;
    name: string;
    tier: ProjectTier | null;
    status: ProjectStatus;
    owner: string | null;
    repositories: ProjectRepository[];
    open_issues: number;
    open_issues_with_pr: number;
    pull_requests: PullRequestRef[];
    /** A sentence or two about it; null until one is written. */
    summary: string | null;
    /** Its tasks that are ready, building, blocked, in review or sent back. */
    task_count: number;
    /** Its drafts and ideas. */
    draft_count: number;
}

/** A project's repo, with where it is on GitHub. */
export type ProjectRepository = RepositoryRef & { url: string };

/** What GET /projects answers: the projects, and how many repos belong to none. */
export interface ProjectList {
    projects: ProjectSummary[];
    unlinked_repositories: number;
}

/** Someone Donna knows about, as /people lists them. */
export interface PersonSummary {
    id: number;
    name: string;
    relationship: string | null;
}

/** What one period cost, in dollars as text ("0.42"), and what for. Code runs are counted, not priced. */
export interface CostPeriodReport {
    total_usd: string;
    calls: number;
    by_purpose: Record<string, { usd: string; calls: number }>;
    code_runs: number;
    code_run_minutes: number;
}

export interface CostSummary {
    today: CostPeriodReport;
    this_month: CostPeriodReport;
    /** Where the month is heading, in dollars as text. */
    projected_usd: string;
}

export type CapabilityName = 'reply' | 'tagging' | 'extraction';

/** A capability's model now, with the margin and floor its switches are weighed by (eval scores, 0 to 1). */
export interface CapabilitySettingSummary {
    capability: CapabilityName;
    model_id: string;
    display_name: string;
    margin: number;
    floor: number;
}

/** Where a model stands for one capability. Money is dollars as text; days are Josh's ("2026-12-03"). */
export interface ModelCapabilitySummary {
    fit: 'proposed' | 'approved' | 'rejected' | null;
    score: number | null;
    cost_per_case_usd: string | null;
    scored_on: string | null;
    in_use: boolean;
}

/** One model in the catalog. Prices are dollars per million tokens, as text; null until Josh gives them. */
export interface ModelSummary {
    model_id: string;
    display_name: string;
    status: 'proposed' | 'active' | 'deprecated' | 'retired';
    retires_on: string | null;
    price: { input: string; output: string; cache_write: string; cache_write_1h: string; cache_read: string } | null;
    capabilities: Record<CapabilityName, ModelCapabilitySummary>;
}

export interface ModelCatalog {
    settings: CapabilitySettingSummary[];
    models: ModelSummary[];
}

/*
 | Josh's code projects, as synced from GitHub. Everything here is read from
 | Donna's own tables: nothing in the app talks to GitHub.
 */

/** A pull request's CI on its latest push, worked out by the server. */
export type CiResult = 'passing' | 'failing' | 'running' | 'none';

export type IssueState = 'open' | 'closed';

export type PullRequestState = 'open' | 'closed' | 'merged';

/** `name` is how the repo is shown: "donna", or "ptrnformat/pattern-parser" when it isn't on Josh's own account. */
export interface RepositoryRef {
    id: number;
    name: string;
}

export interface MilestoneRef {
    id: number;
    title: string;
    /** A calendar date, "2027-01-25", or null. */
    due_on: string | null;
}

export interface PullRequestRef {
    id: number;
    number: number;
    title: string;
    state: PullRequestState;
    draft: boolean;
    ci: CiResult;
    repository: RepositoryRef;
}

export interface IssueRef {
    id: number;
    number: number;
    title: string;
    state: IssueState;
    repository: RepositoryRef;
}

/** A repo as GET /repositories lists it. */
export interface RepositorySummary {
    id: number;
    name: string;
    owner: string;
    private: boolean;
    description: string | null;
    /** Where it is on GitHub. */
    url: string;
    pushed_at: string | null;
    /** Its project, whatever the project's status. It only counts as in a project when that is active or parked. */
    project: { id: number; name: string; status: ProjectStatus | 'dropped' } | null;
}

export interface IssueListItem {
    id: number;
    number: number;
    title: string;
    state: IssueState;
    labels: string[];
    milestone: MilestoneRef | null;
    /** The pull requests that close it. */
    pull_requests: { id: number; number: number; state: PullRequestState; ci: CiResult }[];
}

export interface PullRequestListItem {
    id: number;
    number: number;
    title: string;
    state: PullRequestState;
    draft: boolean;
    ci: CiResult;
}

/** A page of closed issues and pull requests, most recently closed first. */
export interface ClosedWork {
    issues: IssueListItem[];
    pull_requests: PullRequestListItem[];
    next_page: number | null;
}

/** One repo with what the viewer's three tabs list. */
export interface RepositoryDetail extends RepositorySummary {
    default_branch: string;
    /** By path. A skipped one is listed but not stored: too large, or not text. */
    documents: { id: number; path: string; skipped: boolean }[];
    /** Open issues, grouped and ordered by the server: soonest due milestone first, "No milestone" (null) last. */
    issue_groups: { milestone: MilestoneRef | null; issues: IssueListItem[] }[];
    /** The open ones. */
    pull_requests: PullRequestListItem[];
    closed?: ClosedWork;
}

/** A comment on an issue or pull request: someone else's words on GitHub. */
export interface WorkComment {
    id: number;
    kind: 'conversation' | 'review' | 'review_comment';
    author: string;
    body: string;
    /** Orc wrote it: drawn quieter, and signed "Orc". */
    orc: boolean;
    /** One of Donna's build runs wrote it (posting as Josh): drawn quieter, and signed "Donna's run". */
    run: boolean;
    /** Where a review comment sits in the diff. */
    path: string | null;
    line: number | null;
    url: string | null;
    /** Null when GitHub gave no time for it. */
    posted_at: string | null;
}

export interface IssueDetail {
    id: number;
    type: 'issue';
    number: number;
    title: string;
    body: string;
    state: IssueState;
    labels: string[];
    author: string | null;
    assignees: string[];
    milestone: MilestoneRef | null;
    /** Where it is on GitHub, when known. */
    url: string | null;
    opened_at: string | null;
    closed_at: string | null;
    repository: RepositoryRef;
    /** The pull requests that close it. */
    pull_requests: PullRequestRef[];
    comments: WorkComment[];
}

/** One check on a pull request's latest push. */
export interface CheckItem {
    name: string;
    state: 'passed' | 'failed' | 'running' | 'skipped';
    url: string | null;
    /** How long it ran, when known. */
    seconds: number | null;
}

export interface PullRequestDetail {
    id: number;
    type: 'pull_request';
    number: number;
    title: string;
    body: string;
    state: PullRequestState;
    draft: boolean;
    author: string | null;
    assignees: string[];
    milestone: MilestoneRef | null;
    head_branch: string;
    base_branch: string;
    head_sha: string;
    /** Where it is on GitHub, when known. */
    url: string | null;
    opened_at: string | null;
    closed_at: string | null;
    merged_at: string | null;
    repository: RepositoryRef;
    /** The issues it closes. */
    issues: IssueRef[];
    ci: CiResult;
    checks: CheckItem[];
    comments: WorkComment[];
}

/** A README or a doc from a repo, as written. */
export interface DocumentDetail {
    id: number;
    path: string;
    body: string | null;
    /** Why it is listed but not stored, e.g. "too_large". */
    skipped_reason: string | null;
    /** The body was cut for viewing. */
    truncated: boolean;
    size_bytes: number;
    url: string;
    updated_at: string;
    repository: RepositoryRef;
}

/** Something `/doc` found. */
export interface LookupMatch {
    type: 'document';
    id: number;
    /** "#42 Migrate a Shopify store's products" or "docs/launch.md". */
    title: string;
    /** The repo it is in, as shown. */
    repository: string;
}

/** What `/doc` answers: the matches, and what to say when there isn't exactly one. */
export interface Lookup {
    matches: LookupMatch[];
    message: string | null;
}

export type CodeTaskStatus = 'idea' | 'draft' | 'ready' | 'building' | 'blocked' | 'review' | 'revise' | 'done' | 'dropped';

/** A Code Task as the Tasks and Drafts lists show it: only what a row shows. */
export interface CodeTaskSummary {
    id: number;
    /** "Task 42". */
    label: string;
    title: string;
    status: CodeTaskStatus;
    repository: RepositoryRef;
    /** The pull request, with its full GitHub URL; null until the build opens one. */
    pull_request: { number: number; url: string } | null;
}

/** A file sent to a Code Task: a mockup page, a screenshot, a note, or a screenshot of what was built. */
export interface TaskAttachment {
    id: number;
    name: string;
    kind: FileKind;
    attached_as: 'mockup' | 'screenshot' | 'note' | 'result';
}

/**
 * One Code Task as the task view shows it: the row, its spec as markdown (null when it has none),
 * and what was sent to it, in the order it was sent (deleted files left out).
 */
export type CodeTaskDetail = CodeTaskSummary & { spec: string | null; attachments: TaskAttachment[] };
