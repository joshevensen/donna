import type { Page, Route } from "@playwright/test";

/*
 | Donna's API, faked in the browser. It keeps a conversation in memory and
 | answers the same routes the Laravel app does, so the flows below run
 | against the real built front end with no server behind it.
 */

export interface FakeMessage {
    id: number;
    author: "josh" | "donna";
    body: string;
    bubbles: string[];
    source: string;
    status: "pending" | "complete" | "failed";
    in_reply_to_id: number | null;
    error: string | null;
    citations: unknown[];
    sources: {
        type: string;
        label: string;
        url?: string;
        file_id?: number;
        open?: { type: "issue" | "pull_request" | "document"; id: number };
    }[];
    actions: { type: string; label: string }[];
    files: FakeMessageFile[];
    approvals: FakeApproval[];
    client_key: string | null;
    discussion: boolean;
    eval: boolean;
    created_at: string;
}

/** An approval as it rides on a reply: what Donna wants to do, waiting on a tap. */
export interface FakeApproval {
    id: number;
    type: string;
    status: "pending" | "executed" | "failed" | "declined" | "superseded";
    summary: string;
    repository: string | null;
    public: boolean;
    subject: string | null;
    title: string | null;
    text: string | null;
    labels: { add: string[]; remove: string[] } | null;
    pings: string[];
    trust: { doing: string; approved: number; needed: number } | null;
    url: string | null;
    error: string | null;
    unknown: boolean;
    supersedes_id: number | null;
    proposed_at: string;
    decided_at: string | null;
}

export type FakeKind = "markdown" | "csv" | "text" | "pdf" | "image";

/** A file as the API describes it, with the text the viewer shows. */
export interface FakeFile {
    id: number;
    name: string;
    kind: FakeKind;
    mime: string;
    size_bytes: number;
    kept: boolean;
    deleted: boolean;
    extraction: "ready" | "failed";
    extraction_error: string | null;
    meta: Record<string, number | boolean>;
    version: number | null;
    last_author: "josh" | "donna" | null;
    editable: boolean;
    created_at: string;
    updated_at: string;
    body: string | null;
    truncated: boolean;
    table: { columns: string[]; rows: string[][]; total_rows: number } | null;
    task: boolean;
}

export interface FakeMessageFile {
    id: number;
    name: string;
    kind: FakeKind;
    role: "attached" | "created" | "edited" | "opened";
    kept: boolean;
    deleted: boolean;
    size_bytes: number;
    meta: Record<string, number | boolean>;
    note: string | null;
}

type ReplyPlan =
    | { fails: true }
    | {
          fails?: false;
          bubbles: string[];
          sources?: FakeMessage["sources"];
          actions?: FakeMessage["actions"];
          files?: {
              id: number;
              role: FakeMessageFile["role"];
              note?: string;
          }[];
          approvals?: FakeApproval[];
      };

/** What the server can't read, by extension: enough to stand in for its content sniffing. */
const UNSUPPORTED = /\.(xlsx?|docx?|zip|pages|numbers|heic)$/i;

const KINDS: [RegExp, FakeKind, string][] = [
    [/\.(md|markdown|txt)$/i, "markdown", "text/markdown"],
    [/\.csv$/i, "csv", "text/csv"],
    [/\.pdf$/i, "pdf", "application/pdf"],
    [/\.(jpe?g|png|webp|gif)$/i, "image", "image/jpeg"],
];

/** A 1x1 PNG, served for any image's bytes. */
const PIXEL = Buffer.from(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==",
    "base64",
);

const COSTS = { today: "0.42", cycle: "12.30", projected: "42.37" };

/** One period of GET /costs, shaped like App\Costs\CostReport::for. */
export interface FakeCostReport {
    period: string;
    from: string;
    until: string;
    total_usd: string;
    calls: number;
    web_searches: number;
    by_purpose: Record<string, { usd: string; calls: number }>;
    code_runs: number;
    code_run_minutes: number;
}

type Ci = "passing" | "failing" | "running" | "none";

/** A project as GET /projects sends it, with what its line and its card say. */
export interface FakeProject {
    id: number;
    name: string;
    tier: "main" | "secondary" | "fun" | null;
    status: "active" | "parked" | "proposed";
    owner: string | null;
    repositories: { id: number; name: string; url: string }[];
    open_issues: number;
    open_issues_with_pr: number;
    pull_requests: {
        id: number;
        number: number;
        title: string;
        state: "open" | "closed" | "merged";
        draft: boolean;
        ci: Ci;
        repository: { id: number; name: string };
    }[];
    summary: string | null;
    task_count: number;
    draft_count: number;
}

/** A Code Task as GET /code-tasks lists it; GET /code-tasks/{id} adds its spec. */
export interface FakeCodeTask {
    id: number;
    label: string;
    title: string;
    status: string;
    repository: { id: number; name: string };
    pull_request: { number: number; url: string } | null;
    spec?: string | null;
}

export interface FakeMilestone {
    id: number;
    title: string;
    due_on: string | null;
}

export interface FakeComment {
    id: number;
    kind: "conversation" | "review" | "review_comment";
    author: string;
    body: string;
    orc: boolean;
    run: boolean;
    path: string | null;
    line: number | null;
    url: string | null;
    posted_at: string;
}

/** An issue as GET /issues/{id} sends it. */
export interface FakeIssue {
    id: number;
    type: "issue";
    number: number;
    title: string;
    body: string;
    state: "open" | "closed";
    labels: string[];
    author: string | null;
    assignees: string[];
    milestone: FakeMilestone | null;
    url: string;
    opened_at: string | null;
    closed_at: string | null;
    repository: { id: number; name: string };
    pull_requests: FakeProject["pull_requests"];
    comments: FakeComment[];
}

/** A pull request as GET /pull-requests/{id} sends it. */
export interface FakePullRequest {
    id: number;
    type: "pull_request";
    number: number;
    title: string;
    body: string;
    state: "open" | "closed" | "merged";
    draft: boolean;
    author: string | null;
    assignees: string[];
    milestone: FakeMilestone | null;
    head_branch: string;
    base_branch: string;
    head_sha: string;
    url: string;
    opened_at: string | null;
    closed_at: string | null;
    merged_at: string | null;
    repository: { id: number; name: string };
    issues: {
        id: number;
        number: number;
        title: string;
        state: "open" | "closed";
        repository: { id: number; name: string };
    }[];
    ci: Ci;
    checks: {
        name: string;
        state: "passed" | "failed" | "running" | "skipped";
        url: string | null;
        seconds: number | null;
    }[];
    comments: FakeComment[];
}

/** A doc as GET /documents/{id} sends it. */
export interface FakeDocument {
    id: number;
    path: string;
    body: string | null;
    skipped_reason: string | null;
    truncated: boolean;
    size_bytes: number;
    url: string;
    updated_at: string;
    repository: { id: number; name: string };
}

/** A repo as GET /repositories lists it. What its tabs hold is worked out from the issues, pull requests and docs above. */
export interface FakeRepository {
    id: number;
    name: string;
    owner: string;
    private: boolean;
    description: string | null;
    url: string;
    pushed_at: string | null;
    project: {
        id: number;
        name: string;
        status: "active" | "parked" | "proposed" | "dropped";
    } | null;
    default_branch: string;
}

export class FakeDonna {
    signedIn = true;
    messages: FakeMessage[] = [];

    /** While true, sends never reach the "server": the request fails like a dropped connection. */
    dropSends = false;

    /** How many sends were dropped that way. */
    droppedSends = 0;

    /** What Donna says next; consumed one per reply. Falls back to a one-bubble answer. */
    replies: ReplyPlan[] = [];

    /** How many times a pending reply is polled before it finishes. */
    pollsUntilReply = 1;

    /** Every tap on an approval card that reached the server. */
    taps: { id: number; decision: "approve" | "decline" }[] = [];

    /** Every send the server accepted, with the key and the files it carried. */
    sends: { key: string | null; body: string; fileIds: number[] }[] = [];

    /** Every file the server holds. */
    files: FakeFile[] = [];

    /** The code that signs in. */
    code = "123456";

    /** How many times a sign-in email was asked for. */
    codeRequests = 0;

    /** What /projects answers from: the projects that aren't dropped, as the API sends them. */
    projects: FakeProject[] = [
        {
            id: 1,
            name: "Donna",
            tier: "main",
            status: "active",
            owner: null,
            repositories: [],
            open_issues: 0,
            open_issues_with_pr: 0,
            pull_requests: [],
            summary: null,
            task_count: 0,
            draft_count: 0,
        },
        {
            id: 2,
            name: "Kitchen remodel",
            tier: "secondary",
            status: "active",
            owner: "Kristen",
            repositories: [],
            open_issues: 0,
            open_issues_with_pr: 0,
            pull_requests: [],
            summary: null,
            task_count: 0,
            draft_count: 0,
        },
    ];

    /** What /repos, the viewer, `/doc` answers from: nothing, until `seedRepos()` syncs some. */
    repositories: FakeRepository[] = [];
    issues: FakeIssue[] = [];
    pullRequests: FakePullRequest[] = [];
    documents: FakeDocument[] = [];

    /** How many repos GET /projects says are in no project. */
    unlinkedRepositories = 0;

    /** Every lookup `/doc` made, as the query it sent. */
    lookups: Record<string, string>[] = [];

    /** What GET /code-tasks answers, for the Tasks and Drafts lists; each task's spec only comes with GET /code-tasks/{id}. */
    codeTasks: FakeCodeTask[] = [];

    /** What /people answers from: everyone but Josh and Donna. */
    people: { id: number; name: string; relationship: string | null }[] = [
        { id: 3, name: "Kristen", relationship: "wife" },
        { id: 4, name: "Sam", relationship: null },
    ];

    /** While true, GET /costs fails like a server error. */
    failCommands = false;

    /** What /cost answers from: the two reports GET /costs returns. */
    commandCosts: { today: FakeCostReport; this_month: FakeCostReport } = {
        today: {
            period: "today",
            from: "2026-11-28",
            until: "2026-11-28",
            total_usd: "0.42",
            calls: 18,
            web_searches: 0,
            by_purpose: {
                embedding: { usd: "0.01", calls: 3 },
                reply: { usd: "0.39", calls: 12 },
                tagging: { usd: "0.02", calls: 3 },
            },
            code_runs: 0,
            code_run_minutes: 0,
        },
        this_month: {
            period: "this_month",
            from: "2026-11-01",
            until: "2026-11-30",
            total_usd: "6.10",
            calls: 241,
            web_searches: 2,
            code_runs: 0,
            code_run_minutes: 0,
            by_purpose: {
                embedding: { usd: "0.08", calls: 31 },
                extraction: { usd: "1.12", calls: 27 },
                reply: { usd: "4.71", calls: 158 },
                tagging: { usd: "0.19", calls: 25 },
            },
        },
    };

    private nextId = 1;
    private nextFileId = 1;
    private plans = new Map<number, { polls: number; plan: ReplyPlan }>();

    /** Put a file on the server, as if it had been uploaded or written earlier. */
    file(
        name: string,
        text: string | null,
        extra: Partial<FakeFile> = {},
    ): FakeFile {
        const [, kind, mime] = KINDS.find(([pattern]) =>
            pattern.test(name),
        ) ?? [null, "text" as FakeKind, "text/plain"];
        const now = new Date().toISOString();
        const rows =
            kind === "csv" && text !== null
                ? text
                      .trim()
                      .split("\n")
                      .map((line) => line.split(","))
                : null;

        const file: FakeFile = {
            id: this.nextFileId++,
            name,
            kind,
            mime,
            size_bytes: text?.length ?? 2048,
            kept: false,
            deleted: false,
            task: false,
            extraction: "ready",
            extraction_error: null,
            meta:
                rows !== null
                    ? { rows: rows.length - 1, columns: rows[0]!.length }
                    : kind === "markdown" && text !== null
                      ? { lines: text.split("\n").length }
                      : {},
            version: kind === "image" ? null : 1,
            last_author: kind === "image" ? null : "josh",
            editable: kind === "markdown",
            created_at: now,
            updated_at: now,
            body: kind === "csv" || kind === "image" ? null : text,
            truncated: false,
            table:
                rows !== null
                    ? {
                          columns: rows[0]!,
                          rows: rows.slice(1),
                          total_rows: rows.length - 1,
                      }
                    : null,
            ...extra,
        };

        this.files.push(file);

        return file;
    }

    /**
     * Josh's code projects as the sync would have left them: Fibermade with
     * two repos, Donna with one, and a repo in no project. Issue #42 in
     * fibermade-app has a passing pull request; #44's is failing.
     */
    seedRepos(): void {
        const now = Date.now();
        const ago = (minutes: number) =>
            new Date(now - minutes * 60_000).toISOString();
        const github = "https://github.com/joshevensen";

        const app = { id: 1, name: "fibermade-app" };
        const website = { id: 2, name: "fibermade-website" };
        const donna = { id: 3, name: "donna" };
        const onGitHub = (repo: { id: number; name: string }) => ({ ...repo, url: `https://github.com/joshevensen/${repo.name}` });
        const fibermade = {
            id: 10,
            name: "Fibermade",
            status: "active" as const,
        };

        this.repositories = [
            {
                ...app,
                owner: "joshevensen",
                private: true,
                description: "The Fibermade app",
                url: `${github}/fibermade-app`,
                pushed_at: ago(120),
                project: fibermade,
                default_branch: "main",
            },
            {
                ...website,
                owner: "joshevensen",
                private: false,
                description: null,
                url: `${github}/fibermade-website`,
                pushed_at: ago(60 * 24 * 7),
                project: fibermade,
                default_branch: "main",
            },
            {
                ...donna,
                owner: "joshevensen",
                private: true,
                description: null,
                url: `${github}/donna`,
                pushed_at: ago(20),
                project: { id: 11, name: "Donna", status: "active" },
                default_branch: "main",
            },
            {
                id: 4,
                name: "ptrnformat/pattern-parser",
                owner: "ptrnformat",
                private: false,
                description: null,
                url: "https://github.com/ptrnformat/pattern-parser",
                pushed_at: ago(60 * 24 * 16),
                project: null,
                default_branch: "main",
            },
        ];

        const launch: FakeMilestone = {
            id: 1,
            title: "Launch",
            due_on: `${new Date(now).getUTCFullYear() + 1}-01-25`,
        };

        const shopify: FakePullRequest = {
            id: 48,
            type: "pull_request",
            number: 48,
            title: "Shopify product import",
            body: "Imports a Shopify product export, one job per file.",
            state: "open",
            draft: false,
            author: "joshevensen",
            assignees: [],
            milestone: null,
            head_branch: "claude/shopify-import",
            base_branch: "main",
            head_sha: "9a1b2c3d4e5f60718293a4b5c6d7e8f901234567",
            url: `${github}/fibermade-app/pull/48`,
            opened_at: ago(60 * 26),
            closed_at: null,
            merged_at: null,
            repository: app,
            issues: [
                {
                    id: 42,
                    number: 42,
                    title: "Migrate a Shopify store's products and stock",
                    state: "open",
                    repository: app,
                },
            ],
            ci: "passing",
            checks: [
                {
                    name: "Tests",
                    state: "passed",
                    url: `${github}/fibermade-app/actions/runs/1`,
                    seconds: 131,
                },
            ],
            comments: [],
        };

        const wholesale: FakePullRequest = {
            ...shopify,
            id: 51,
            number: 51,
            title: "Wholesale order form for shops",
            body: "Shops pick colorways and quantities on one page and send the order to the dyer by email. Prices come from the wholesale tier.",
            head_branch: "claude/wholesale-form",
            head_sha: "3f9c2a1d4e5f60718293a4b5c6d7e8f901234567",
            url: `${github}/fibermade-app/pull/51`,
            issues: [
                {
                    id: 44,
                    number: 44,
                    title: "Wholesale order form for shops",
                    state: "open",
                    repository: app,
                },
            ],
            ci: "failing",
            checks: [
                {
                    name: "Tests",
                    state: "failed",
                    url: `${github}/fibermade-app/actions/runs/2`,
                    seconds: 120,
                },
                {
                    name: "Pint",
                    state: "passed",
                    url: `${github}/fibermade-app/actions/runs/3`,
                    seconds: 18,
                },
                {
                    name: "Build",
                    state: "passed",
                    url: `${github}/fibermade-app/actions/runs/4`,
                    seconds: 41,
                },
            ],
            comments: [
                {
                    id: 1,
                    kind: "review_comment",
                    author: "joshevensen",
                    body: "The minimum should be per colorway, not per order.",
                    orc: false,
                    run: false,
                    path: "OrderForm.tsx",
                    line: 88,
                    url: null,
                    posted_at: ago(60 * 5),
                },
                {
                    id: 2,
                    kind: "review_comment",
                    author: "joshevensen",
                    body: "<!-- orc:reply 1 -->\nFixed: the minimum is checked per colorway, with a test.",
                    orc: true,
                    run: false,
                    path: "OrderForm.tsx",
                    line: 88,
                    url: null,
                    posted_at: ago(60 * 4),
                },
            ],
        };

        this.pullRequests = [shopify, wholesale];

        const ref = (pull: FakePullRequest) => ({
            id: pull.id,
            number: pull.number,
            title: pull.title,
            state: pull.state,
            draft: pull.draft,
            ci: pull.ci,
            repository: pull.repository,
        });

        const issue = (
            number: number,
            title: string,
            extra: Partial<FakeIssue> = {},
        ): FakeIssue => ({
            id: number,
            type: "issue",
            number,
            title,
            body: "",
            state: "open",
            labels: [],
            author: "joshevensen",
            assignees: [],
            milestone: launch,
            url: `${github}/fibermade-app/issues/${number}`,
            opened_at: ago(60 * 24 * 3),
            closed_at: null,
            repository: app,
            pull_requests: [],
            comments: [],
            ...extra,
        });

        this.issues = [
            issue(42, "Migrate a Shopify store's products and stock", {
                labels: ["migration"],
                pull_requests: [ref(shopify)],
                body: [
                    "<!-- orc:issue -->",
                    "A dyer moving from Shopify brings their products, colorways and stock with them, so they can open on Fibermade the same day.",
                    "",
                    "## Acceptance criteria",
                    "- [ ] Import from a Shopify product export (CSV)",
                    "- [x] Colorways become variants; stock carries over",
                    "",
                    "## Decisions",
                    "| # | Where | Decision | Options | Chose | Confidence | Why |",
                    "|---|---|---|---|---|---|---|",
                    "| 1 | `app/Jobs/Import.php:40` | Queue the import | job · inline | job | high | Exports run to thousands of rows |",
                ].join("\n"),
                comments: [
                    {
                        id: 11,
                        kind: "conversation",
                        author: "joshevensen",
                        body: "Studio two goes first. Their export has 180 products.",
                        orc: false,
                        run: false,
                        path: null,
                        line: null,
                        url: null,
                        posted_at: ago(60 * 48),
                    },
                    {
                        id: 12,
                        kind: "conversation",
                        author: "joshevensen",
                        body: "<!-- orc:note -->\nOpened #48. Standard tier.",
                        orc: true,
                        run: false,
                        path: null,
                        line: null,
                        url: null,
                        posted_at: ago(60 * 26),
                    },
                ],
            }),
            issue(44, "Wholesale order form for shops", {
                pull_requests: [ref(wholesale)],
            }),
            issue(45, "Dyer onboarding checklist"),
            issue(39, "Yarn weight filter is case-sensitive", {
                labels: ["bug"],
                milestone: null,
            }),
            issue(31, "Old launch banner", {
                state: "closed",
                closed_at: ago(60 * 24 * 9),
                milestone: null,
            }),
        ];

        this.documents = [
            {
                id: 1,
                path: "README.md",
                body: "# Fibermade\n\nThe marketplace for indie dyers.",
                skipped_reason: null,
                truncated: false,
                size_bytes: 48,
                url: `${github}/fibermade-app/blob/main/README.md`,
                updated_at: ago(60 * 24),
                repository: app,
            },
            {
                id: 2,
                path: "docs/launch.md",
                body: "# Launch\n\nSix dyers live by the end of the festival.",
                skipped_reason: null,
                truncated: false,
                size_bytes: 52,
                url: `${github}/fibermade-app/blob/main/docs/launch.md`,
                updated_at: ago(60 * 3),
                repository: app,
            },
            {
                id: 3,
                path: "docs/launch.md",
                body: "# Website launch\n\n- [ ] DNS",
                skipped_reason: null,
                truncated: false,
                size_bytes: 30,
                url: `${github}/fibermade-website/blob/main/docs/launch.md`,
                updated_at: ago(60 * 24 * 7),
                repository: website,
            },
            {
                id: 4,
                path: "docs/vision.md",
                body: "# Donna\n\nOne place. One context pool. One continuous conversation.\n\n## Principles\n\n- **Anything, anytime**: one continuous conversation",
                skipped_reason: null,
                truncated: false,
                size_bytes: 38_000,
                url: `${github}/donna/blob/main/docs/vision.md`,
                updated_at: ago(20),
                repository: donna,
            },
        ];

        this.projects = [
            {
                id: 10,
                name: "Fibermade",
                tier: "main",
                status: "active",
                owner: null,
                repositories: [onGitHub(app), onGitHub(website)],
                open_issues: 4,
                open_issues_with_pr: 2,
                pull_requests: [ref(shopify), ref(wholesale)],
                summary:
                    "The marketplace for indie dyers. Six dyers live by the end of the festival.",
                task_count: 3,
                draft_count: 1,
            },
            {
                id: 11,
                name: "Donna",
                tier: "main",
                status: "active",
                owner: null,
                repositories: [onGitHub(donna)],
                open_issues: 0,
                open_issues_with_pr: 0,
                pull_requests: [],
                summary: "Josh's personal AI.",
                task_count: 0,
                draft_count: 0,
            },
            {
                id: 2,
                name: "Kitchen remodel",
                tier: "secondary",
                status: "active",
                owner: "Kristen",
                repositories: [],
                open_issues: 0,
                open_issues_with_pr: 0,
                pull_requests: [],
                summary: null,
                task_count: 0,
                draft_count: 0,
            },
            {
                id: 12,
                name: "Storyrift",
                tier: "fun",
                status: "parked",
                owner: null,
                repositories: [],
                open_issues: 0,
                open_issues_with_pr: 0,
                pull_requests: [],
                summary: null,
                task_count: 0,
                draft_count: 0,
            },
        ];

        this.codeTasks = [
            {
                id: 37,
                label: "Task 37",
                title: "Wholesale order form for shops",
                status: "review",
                repository: app,
                pull_request: {
                    number: 51,
                    url: `${github}/fibermade-app/pull/51`,
                },
                spec: "## Goal\n\nShops pick colorways and quantities on one page and send the order to the dyer.",
            },
            {
                id: 38,
                label: "Task 38",
                title: "Shopify product import",
                status: "building",
                repository: app,
                pull_request: null,
                spec: "## Goal\n\nImport a Shopify export.",
            },
            {
                id: 39,
                label: "Task 39",
                title: "Dyer onboarding checklist",
                status: "ready",
                repository: app,
                pull_request: null,
                spec: "## Goal\n\nA checklist.",
            },
            {
                id: 40,
                label: "Task 40",
                title: "Yarn weight filter",
                status: "draft",
                repository: app,
                pull_request: null,
                spec: "## Goal\n\nFilter by weight.",
            },
            {
                id: 41,
                label: "Task 41",
                title: "Voice notes",
                status: "idea",
                repository: donna,
                pull_request: null,
                spec: null,
            },
        ];

        this.unlinkedRepositories = 1;
    }

    /** Donna changes a file, as one of her tools would: a new version that a save based on the old one collides with. */
    donnaEdits(file: FakeFile, body: string): void {
        file.body = body;
        file.version = (file.version ?? 0) + 1;
        file.last_author = "donna";
        file.updated_at = new Date().toISOString();
    }

    /** A file as a message carries it. Its name and keep state are read when asked for, as the API does. */
    attachment(
        file: FakeFile,
        role: FakeMessageFile["role"] = "attached",
        note: string | null = null,
    ): FakeMessageFile {
        return {
            id: file.id,
            name: file.name,
            kind: file.kind,
            role,
            kept: file.kept,
            deleted: file.deleted,
            size_bytes: file.size_bytes,
            meta: file.meta,
            note,
        };
    }

    /** A comment waiting for a tap, as the API describes it. */
    approval(text: string, extra: Partial<FakeApproval> = {}): FakeApproval {
        return {
            id: this.nextId++,
            type: "github.comment",
            status: "pending",
            summary: "Comment on fibermade-app #42",
            repository: "fibermade-app",
            public: false,
            subject: "Migrate a Shopify store's products and stock",
            title: null,
            text,
            labels: null,
            pings: [],
            trust: null,
            url: null,
            error: null,
            unknown: false,
            supersedes_id: null,
            proposed_at: new Date().toISOString(),
            decided_at: null,
            ...extra,
        };
    }

    /** Add a finished message to the history. */
    said(
        author: "josh" | "donna",
        body: string,
        at: string,
        extra: Partial<FakeMessage> = {},
    ): FakeMessage {
        const message: FakeMessage = {
            id: this.nextId++,
            author,
            body,
            bubbles: author === "donna" ? body.split("\n---\n") : [body],
            source: "web",
            status: "complete",
            in_reply_to_id: null,
            error: null,
            citations: [],
            sources: [],
            actions: [],
            files: [],
            approvals: [],
            client_key: null,
            discussion: false,
            eval: false,
            created_at: at,
            ...extra,
        };

        this.messages.push(message);

        return message;
    }

    async install(page: Page): Promise<void> {
        await page.route("**/sanctum/csrf-cookie", (route) =>
            route.fulfill({
                status: 204,
                headers: { "Set-Cookie": "XSRF-TOKEN=fake-token; Path=/" },
            }),
        );

        await page.route("**/api/v1/**", (route) => this.handle(route));
    }

    private async handle(route: Route): Promise<void> {
        const request = route.request();
        const url = new URL(request.url());
        const path = url.pathname.replace("/api/v1", "");
        const method = request.method();
        const json = (status: number, body: unknown = null) =>
            route.fulfill({
                status,
                contentType: "application/json",
                body: body === null ? "" : JSON.stringify(body),
            });

        if (path === "/auth/login-code" && method === "POST") {
            this.codeRequests += 1;

            return json(202);
        }

        if (path === "/auth/verify" && method === "POST") {
            if (request.postDataJSON().code.replace(/\s/g, "") !== this.code) {
                return json(422, {
                    message: "Nope.",
                    errors: {
                        code: [
                            "That code didn't work. Check it, or ask for a new one.",
                        ],
                    },
                });
            }

            this.signedIn = true;

            return json(200, { data: this.me() });
        }

        if (path === "/auth/verify-link" && method === "POST") {
            this.signedIn = true;

            return json(200, { data: this.me() });
        }

        if (path === "/auth/revoke" && method === "POST") {
            this.signedIn = false;

            return json(204);
        }

        if (!this.signedIn) {
            return json(401, { message: "Unauthenticated." });
        }

        if (path === "/auth/logout" || path === "/auth/logout-everywhere") {
            this.signedIn = false;

            return json(204);
        }

        if (path === "/presence" || path === "/push-subscriptions") {
            return json(204);
        }

        if (path === "/me") {
            return json(200, { data: this.me() });
        }

        if (path === "/projects" && method === "GET") {
            return json(200, {
                data: this.projects,
                meta: { unlinked_repositories: this.unlinkedRepositories },
            });
        }

        if (path === "/repositories" && method === "GET") {
            return json(200, {
                data: this.repositories.map(
                    ({ default_branch, ...summary }) => summary,
                ),
            });
        }

        const repository = /^\/repositories\/(\d+)$/.exec(path);

        if (repository && method === "GET") {
            const detail = this.repository(
                Number(repository[1]),
                url.searchParams.has("closed"),
            );

            return detail
                ? json(200, { data: detail })
                : json(404, { message: "Not found." });
        }

        const work = /^\/(issues|pull-requests|documents)\/(\d+)$/.exec(path);

        if (work && method === "GET") {
            const id = Number(work[2]);
            const found = (
                work[1] === "issues"
                    ? this.issues
                    : work[1] === "pull-requests"
                      ? this.pullRequests
                      : this.documents
            ).find((candidate) => candidate.id === id);

            return found
                ? json(200, { data: found })
                : json(404, { message: "Not found." });
        }

        if (path === "/code-tasks" && method === "GET") {
            return json(200, {
                data: this.codeTasks.map(({ spec, ...listed }) => listed),
            });
        }

        const codeTask = /^\/code-tasks\/(\d+)$/.exec(path);

        if (codeTask && method === "GET") {
            const found = this.codeTasks.find(
                (candidate) => candidate.id === Number(codeTask[1]),
            );

            return found
                ? json(200, { data: { ...found, spec: found.spec ?? null, attachments: [] } })
                : json(404, { message: "Not found." });
        }

        if (path === "/lookup" && method === "GET") {
            return json(200, { data: this.lookup(url.searchParams) });
        }

        if (path === "/people" && method === "GET") {
            return json(200, { data: this.people });
        }

        if (path === "/costs" && method === "GET") {
            if (this.failCommands) {
                return json(500, { message: "Server Error" });
            }

            return json(200, { data: this.commandCosts });
        }

        if (path === "/messages" && method === "GET") {
            return json(200, this.page(url.searchParams));
        }

        if (path === "/messages" && method === "POST") {
            if (this.dropSends) {
                this.droppedSends += 1;

                return route.abort("connectionfailed");
            }

            const sent = request.postDataJSON();

            return json(202, {
                data: this.accept(
                    sent.body,
                    request.headers()["idempotency-key"] ?? null,
                    sent.file_ids ?? [],
                ),
            });
        }

        if (path === "/files" && method === "POST") {
            return this.upload(route);
        }

        if (path === "/files" && method === "GET") {
            const listed = this.files.filter((file) => !file.deleted);

            return json(200, {
                data: [
                    ...listed.filter((file) => file.kept),
                    ...listed.filter((file) => !file.kept),
                ].map(({ body, truncated, table, ...item }) => item),
            });
        }

        const content = /^\/files\/(\d+)\/content$/.exec(path);

        if (content && method === "GET") {
            const file = this.files.find(
                (candidate) => candidate.id === Number(content[1]),
            );

            return file?.kind === "image"
                ? route.fulfill({
                      status: 200,
                      contentType: "image/png",
                      body: PIXEL,
                  })
                : route.fulfill({
                      status: 200,
                      contentType: "text/plain",
                      body: file?.body ?? "",
                  });
        }

        const one = /^\/files\/(\d+)$/.exec(path);

        if (one) {
            const file = this.files.find(
                (candidate) =>
                    candidate.id === Number(one[1]) && !candidate.deleted,
            );

            if (!file) {
                return json(404, { message: "Not found." });
            }

            if (method === "GET") {
                return json(200, { data: file });
            }

            if (method === "PATCH") {
                Object.assign(file, request.postDataJSON());

                return json(200, { data: file });
            }

            if (method === "PUT") {
                const save = request.postDataJSON();

                // Someone changed the file since this text was started: nothing is saved.
                if (save.base_version !== file.version) {
                    return json(409, {
                        message: "The file changed while you were editing.",
                        data: file,
                    });
                }

                file.body = save.body;
                file.version = (file.version ?? 0) + 1;
                file.last_author = "josh";
                file.updated_at = new Date().toISOString();

                return json(200, { data: file });
            }
        }

        const retry = /^\/messages\/(\d+)\/retry$/.exec(path);

        if (retry && method === "POST") {
            const reply = this.find(Number(retry[1]));

            reply.status = "pending";
            reply.error = null;
            this.plan(reply);

            return json(202, { data: reply });
        }

        if (path === "/actions/decline" && method === "POST") {
            const waiting = this.messages
                .flatMap((message) => message.approvals)
                .filter((approval) => approval.status === "pending");

            for (const approval of waiting) {
                approval.status = "declined";
            }

            return json(200, { declined: waiting.length });
        }

        const tap = /^\/actions\/(\d+)\/(approve|decline)$/.exec(path);

        if (tap && method === "POST") {
            const approval = this.messages
                .flatMap((message) => message.approvals)
                .find((candidate) => candidate.id === Number(tap[1]))!;

            this.taps.push({
                id: approval.id,
                decision: tap[2] as "approve" | "decline",
            });

            // The real API runs a pending action once; anything else comes back as it stands.
            if (approval.status === "pending") {
                approval.status =
                    tap[2] === "decline" ? "declined" : "executed";
                approval.url =
                    tap[2] === "approve"
                        ? "https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-99"
                        : null;
                approval.decided_at = new Date().toISOString();
            }

            return json(200, { data: approval });
        }

        const message = /^\/messages\/(\d+)$/.exec(path);

        if (message && method === "GET") {
            return json(200, {
                data: this.poll(this.find(Number(message[1]))),
            });
        }

        return json(404, { message: `The fake API has no ${method} ${path}.` });
    }

    /** One repo with what its tabs list: docs by path, open issues grouped by milestone, open pull requests. */
    private repository(id: number, closed: boolean) {
        const repo = this.repositories.find((candidate) => candidate.id === id);

        if (!repo) {
            return null;
        }

        const listed = (issue: FakeIssue) => ({
            id: issue.id,
            number: issue.number,
            title: issue.title,
            state: issue.state,
            labels: issue.labels,
            milestone: issue.milestone,
            pull_requests: issue.pull_requests.map(
                ({ id, number, state, ci }) => ({ id, number, state, ci }),
            ),
        });

        const pull = ({
            id,
            number,
            title,
            state,
            draft,
            ci,
        }: FakePullRequest) => ({ id, number, title, state, draft, ci });
        const issues = this.issues.filter(
            (issue) => issue.repository.id === id,
        );
        const pulls = this.pullRequests.filter(
            (candidate) => candidate.repository.id === id,
        );
        const open = issues.filter((issue) => issue.state === "open");
        const milestones = [
            ...new Map(
                open
                    .filter((issue) => issue.milestone !== null)
                    .map((issue) => [issue.milestone!.id, issue.milestone!]),
            ).values(),
        ];

        return {
            ...repo,
            documents: this.documents
                .filter((doc) => doc.repository.id === id)
                .map((doc) => ({
                    id: doc.id,
                    path: doc.path,
                    skipped: doc.skipped_reason !== null,
                }))
                .sort((one, other) => one.path.localeCompare(other.path)),
            issue_groups: [...milestones, null]
                .map((milestone) => ({
                    milestone,
                    issues: open
                        .filter(
                            (issue) =>
                                (issue.milestone?.id ?? null) ===
                                (milestone?.id ?? null),
                        )
                        .map(listed),
                }))
                .filter((group) => group.issues.length > 0),
            pull_requests: pulls
                .filter((candidate) => candidate.state === "open")
                .map(pull),
            ...(closed
                ? {
                      closed: {
                          issues: issues
                              .filter((issue) => issue.state === "closed")
                              .map(listed),
                          pull_requests: pulls
                              .filter((candidate) => candidate.state !== "open")
                              .map(pull),
                          next_page: null,
                      },
                  }
                : {}),
        };
    }

    /**
     * `/doc`, matched roughly the way the server does: the repo by name, or
     * every repo of the project by that name; then the doc by path, by file name, or by a part of its path.
     */
    private lookup(query: URLSearchParams) {
        this.lookups.push(Object.fromEntries(query));

        const named = (query.get("repo") ?? "").toLowerCase();
        const repos = this.repositories.filter(
            (repo) =>
                repo.name.toLowerCase() === named ||
                (repo.project !== null &&
                    repo.project.name.toLowerCase() === named),
        );
        const ids = new Set(repos.map((repo) => repo.id));

        if (repos.length === 0) {
            return {
                matches: [],
                message: `I don't have a repo or project called "${query.get("repo")}". /repos lists them.`,
            };
        }

        const wanted = (query.get("q") ?? "").toLowerCase();
        const docs = this.documents.filter((doc) => ids.has(doc.repository.id));
        const name = (path: string) =>
            path.split("/").pop()!.replace(/\.md$/i, "").toLowerCase();

        const found = [
            docs.filter((doc) => doc.path.toLowerCase() === wanted),
            docs.filter((doc) => name(doc.path) === wanted),
            docs.filter((doc) => doc.path.toLowerCase().includes(wanted)),
        ].find((tier) => tier.length > 0);

        const matches = (found ?? []).map((doc) => ({
            type: "document",
            id: doc.id,
            title: doc.path,
            repository: doc.repository.name,
        }));

        return {
            matches,
            message:
                matches.length === 0
                    ? `There's no doc called "${query.get("q")}" in ${repos[0]!.name}.`
                    : matches.length > 1
                      ? `${matches.length === 2 ? "Two" : matches.length} docs match. Which one?`
                      : null,
        };
    }

    private me() {
        return {
            name: "Josh",
            timezone: "America/Chicago",
            discussion: false,
            eval: false,
            push: { configured: false, public_key: null },
        };
    }

    private find(id: number): FakeMessage {
        const message = this.messages.find((candidate) => candidate.id === id);

        if (!message) {
            throw new Error(`The fake API has no message ${id}.`);
        }

        return message;
    }

    private page(query: URLSearchParams) {
        const limit = Number(query.get("limit") ?? 20);

        if (query.has("after")) {
            const newer = this.messages.filter(
                (message) => message.id > Number(query.get("after")),
            );

            return {
                data: newer.slice(0, limit),
                meta: {
                    next_after:
                        newer.length > limit ? newer[limit - 1]!.id : null,
                    costs: COSTS,
                },
            };
        }

        const before = query.has("before")
            ? Number(query.get("before"))
            : Infinity;
        const older = this.messages
            .filter((message) => message.id < before)
            .reverse();

        return {
            data: older.slice(0, limit),
            meta: {
                next_before: older.length > limit ? older[limit - 1]!.id : null,
                costs: COSTS,
            },
        };
    }

    /**
     * Take an upload. The file's name and text are read out of the multipart
     * body; what the real server would refuse by sniffing is refused here by
     * its extension.
     */
    private async upload(route: Route): Promise<void> {
        const raw = route.request().postDataBuffer()?.toString("latin1") ?? "";
        const name = /filename="([^"]*)"/.exec(raw)?.[1] ?? "upload";
        const text =
            /\r\n\r\n([\s\S]*?)\r\n--/.exec(
                raw.slice(raw.indexOf("filename=")),
            )?.[1] ?? "";

        if (UNSUPPORTED.test(name)) {
            return route.fulfill({
                status: 422,
                contentType: "application/json",
                body: JSON.stringify({
                    message: "Unsupported. Text, PDF and images only",
                    errors: {
                        file: ["Unsupported. Text, PDF and images only"],
                    },
                }),
            });
        }

        const { body, truncated, table, ...item } = this.file(name, text);

        return route.fulfill({
            status: 201,
            contentType: "application/json",
            body: JSON.stringify({ data: item }),
        });
    }

    /** Save a send, or return the original pair when its key has been seen before. */
    private accept(body: string, key: string | null, fileIds: number[] = []) {
        const existing =
            key === null
                ? undefined
                : this.messages.find((message) => message.client_key === key);

        if (existing) {
            return {
                message: existing,
                reply:
                    this.messages.find(
                        (message) => message.in_reply_to_id === existing.id,
                    ) ?? null,
            };
        }

        this.sends.push({ key, body, fileIds });

        const now = new Date().toISOString();
        const attached = fileIds.map((id) =>
            this.attachment(this.files.find((file) => file.id === id)!),
        );

        // The real API returns no bubbles for a message with no text.
        const message = this.said("josh", body, now, {
            client_key: key,
            files: attached,
            bubbles: body === "" ? [] : [body],
        });
        const reply = this.said("donna", "", now, {
            status: "pending",
            bubbles: [],
            in_reply_to_id: message.id,
        });

        this.plan(reply);

        return { message, reply };
    }

    private plan(reply: FakeMessage): void {
        this.plans.set(reply.id, {
            polls: 0,
            plan: this.replies.shift() ?? { bubbles: ["Got it."] },
        });
    }

    /** A pending reply finishes after it has been polled enough times. */
    private poll(message: FakeMessage): FakeMessage {
        const planned = this.plans.get(message.id);

        if (message.status !== "pending" || !planned) {
            return message;
        }

        planned.polls += 1;

        if (planned.polls < this.pollsUntilReply) {
            return message;
        }

        this.plans.delete(message.id);

        if (planned.plan.fails) {
            message.status = "failed";
            message.error = "Donna could not reply.";
        } else {
            message.status = "complete";
            message.bubbles = planned.plan.bubbles;
            message.body = planned.plan.bubbles.join("\n---\n");
            message.sources = planned.plan.sources ?? [];
            message.actions = planned.plan.actions ?? [];
            message.approvals = planned.plan.approvals ?? [];

            // A changed draft replaces the one it names, wherever that card is.
            for (const draft of message.approvals) {
                const old = this.messages
                    .flatMap((other) => other.approvals)
                    .find((approval) => approval.id === draft.supersedes_id);

                if (old) {
                    old.status = "superseded";
                }
            }
            message.files = (planned.plan.files ?? []).map((touched) =>
                this.attachment(
                    this.files.find((file) => file.id === touched.id)!,
                    touched.role,
                    touched.note ?? null,
                ),
            );
        }

        return message;
    }
}
