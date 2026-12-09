import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { api } from "../api/client";
import type {
    CodeTaskStatus,
    CodeTaskSummary,
    FileItem,
    ProjectSummary,
} from "../api/types";
import type { FileState } from "../lib/files";
import { DraftList, FileList, ProjectList, TaskList } from "./Lists";

vi.mock("../api/client", async (original) => ({
    ...(await original<typeof import("../api/client")>()),
    api: { projects: vi.fn(), codeTasks: vi.fn(), files: vi.fn() },
}));

/*
 | Task 38: the four read-only lists beside the chat (or under the tab bar on
 | a phone). Each fetches what it shows when it is shown.
 */

function project(overrides: Partial<ProjectSummary>): ProjectSummary {
    return {
        id: 1,
        name: "Fibermade",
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
        ...overrides,
    };
}

function task(
    id: number,
    title: string,
    status: CodeTaskStatus,
    repository = "donna",
    pull_request: CodeTaskSummary["pull_request"] = null,
): CodeTaskSummary {
    return {
        id,
        label: `Task ${id}`,
        title,
        status,
        repository: { id: repository === "donna" ? 1 : 2, name: repository },
        pull_request,
    };
}

function file(overrides: Partial<FileItem>): FileItem {
    return {
        id: 7,
        name: "stripe-payouts-nov.csv",
        kind: "csv",
        mime: "text/csv",
        size_bytes: 49_152,
        kept: false,
        deleted: false,
        extraction: "ready",
        extraction_error: null,
        meta: { rows: 2 },
        version: 1,
        last_author: "josh",
        editable: false,
        created_at: "2026-11-27T20:03:00Z",
        updated_at: "2026-11-27T20:03:00Z",
        ...overrides,
    };
}

const texts = (elements: Element[]) =>
    elements.map((element) => element.textContent?.trim());

/** Whether `first` comes before `second` in the page. */
const before = (first: Element, second: Element) =>
    (first.compareDocumentPosition(second) &
        Node.DOCUMENT_POSITION_FOLLOWING) !==
    0;

describe("the Projects list", () => {
    // Task 38 AC-10, Task 45 AC-22, AC-23: cards grouped Active, Parked, Proposed, two to a row in a grid, with the name, repos and counts, and no summary.
    it("groups the cards Active, Parked, Proposed in a grid, each with its name, repos and counts of tasks and drafts, and no summary", async () => {
        vi.mocked(api.projects).mockResolvedValue({
            projects: [
                project({
                    id: 4,
                    name: "Garage gym",
                    status: "proposed",
                    tier: null,
                }),
                project({
                    id: 1,
                    name: "Fibermade",
                    summary:
                        "The marketplace for indie dyers. Six dyers live by launch.",
                    repositories: [
                        {
                            id: 1,
                            name: "fibermade-app",
                            url: "https://github.com/joshevensen/fibermade-app",
                        },
                        {
                            id: 2,
                            name: "fibermade-website",
                            url: "https://github.com/joshevensen/fibermade-website",
                        },
                    ],
                    task_count: 3,
                    draft_count: 1,
                }),
                project({
                    id: 3,
                    name: "Storyrift",
                    status: "parked",
                    tier: "fun",
                    summary: "A story game.",
                }),
                project({
                    id: 2,
                    name: "Donna",
                    repositories: [
                        {
                            id: 3,
                            name: "donna",
                            url: "https://github.com/joshevensen/donna",
                        },
                    ],
                    task_count: 1,
                    draft_count: 2,
                }),
            ],
            unlinked_repositories: 0,
        });

        const { container } = render(<ProjectList />);

        await screen.findByText("Garage gym");

        expect(
            texts([...container.querySelectorAll(".project-card__name")]),
        ).toEqual(["Fibermade", "Donna", "Storyrift", "Garage gym"]);
        expect(
            before(screen.getByText("Active"), screen.getByText("Parked")),
        ).toBe(true);
        expect(
            before(screen.getByText("Parked"), screen.getByText("Proposed")),
        ).toBe(true);
        expect(
            before(
                screen.getByText("Proposed"),
                screen.getByText("Garage gym"),
            ),
        ).toBe(true);

        // Each group's cards sit in one grid, in order.
        const active = screen.getByRole("region", { name: "Active" });
        const grids = active.querySelectorAll(".project-grid");

        expect(grids).toHaveLength(1);
        expect(
            texts([...grids[0]!.querySelectorAll(".project-card__name")]),
        ).toEqual(["Fibermade", "Donna"]);
        expect(
            container.querySelectorAll(".project-grid .project-card"),
        ).toHaveLength(4);

        const fibermade = container.querySelector(".project-card")!;

        expect(
            texts([...fibermade.querySelectorAll(".project-card__repo")]),
        ).toEqual(["fibermade-app", "fibermade-website"]);
        expect(
            within(fibermade as HTMLElement).getByText("3 tasks · 1 draft"),
        ).toBeTruthy();
        expect(screen.getByText("1 task · 2 drafts")).toBeTruthy();
        expect(screen.getAllByText("No tasks · no drafts")).toHaveLength(2);
        expect(
            screen.queryByText(
                "The marketplace for indie dyers. Six dyers live by launch.",
            ),
        ).toBeNull();
        expect(screen.queryByText("A story game.")).toBeNull();
        expect(container.querySelector(".project-card__summary")).toBeNull();
    });

    // Task 45 AC-7, AC-10: a repo tag opens the repo on GitHub in a new tab.
    it("makes each repo tag a link to the repo on GitHub, opened in a new tab", async () => {
        vi.mocked(api.projects).mockResolvedValue({
            projects: [
                project({
                    repositories: [
                        {
                            id: 1,
                            name: "fibermade-app",
                            url: "https://github.com/joshevensen/fibermade-app",
                        },
                        {
                            id: 2,
                            name: "fibermade-website",
                            url: "https://github.com/joshevensen/fibermade-website",
                        },
                    ],
                }),
            ],
            unlinked_repositories: 0,
        });

        render(<ProjectList />);

        const app = await screen.findByRole("link", { name: "fibermade-app" });
        const site = screen.getByRole("link", { name: "fibermade-website" });

        expect(app.getAttribute("href")).toBe(
            "https://github.com/joshevensen/fibermade-app",
        );
        expect(site.getAttribute("href")).toBe(
            "https://github.com/joshevensen/fibermade-website",
        );

        for (const tag of [app, site]) {
            expect(tag.classList.contains("project-card__repo")).toBe(true);
            expect(tag.getAttribute("target")).toBe("_blank");
            expect(tag.getAttribute("rel")).toBe("noopener noreferrer");
        }
    });

    // Task 38 AC-10, Task 45 AC-8: no group for repos in no project, and the card itself is nothing to tap; only its tags are links.
    it('has no "Not in a project" group, and the card is nothing to tap: only its repo tags are links', async () => {
        vi.mocked(api.projects).mockResolvedValue({
            projects: [
                project({
                    repositories: [
                        {
                            id: 1,
                            name: "fibermade-app",
                            url: "https://github.com/joshevensen/fibermade-app",
                        },
                    ],
                }),
            ],
            unlinked_repositories: 2,
        });

        const { container } = render(<ProjectList />);

        await screen.findByText("Fibermade");

        expect(screen.queryByText(/Not in a project/)).toBeNull();
        expect(screen.queryByText(/in a project\./)).toBeNull();

        const cards = container.querySelectorAll(".project-card");

        expect(cards).toHaveLength(1);
        expect(cards[0]!.tagName).toBe("DIV");
        expect(cards[0]!.getAttribute("role")).toBeNull();
        expect(cards[0]!.getAttribute("tabindex")).toBeNull();
        expect(screen.queryAllByRole("button")).toEqual([]);
        expect(
            screen.getAllByRole("link").map((link) => link.textContent),
        ).toEqual(["fibermade-app"]);
    });
});

describe("the Tasks list", () => {
    // Task 38 AC-12, Task 45 AC-14: by repo, then review, blocked, building with revise, ready, with no status sub-headers.
    it("groups what is in flight by repo, ordered review, blocked, building, ready, with no status sub-headers, leaving drafts and finished work out", async () => {
        vi.mocked(api.codeTasks).mockResolvedValue([
            task(1, "Shopify import", "ready", "fibermade-app"),
            task(2, "Lists column", "building"),
            task(3, "Wholesale order form", "review", "fibermade-app", {
                number: 51,
                url: "https://github.com/joshevensen/fibermade-app/pull/51",
            }),
            task(4, "Projected cost", "ready"),
            task(5, "Header icon", "blocked"),
            task(6, "Dyer onboarding", "ready", "fibermade-app"),
            task(8, "An idea", "idea"),
            task(9, "A draft", "draft"),
            task(10, "Shipped", "done"),
            task(11, "Given up", "dropped"),
            task(12, "Sent back", "revise"),
        ]);

        const { container } = render(<TaskList onOpen={vi.fn()} />);

        await screen.findByText("Lists column");

        // Rows in the order shown: donna first (A to Z), its blocked, building (with revise), ready; then fibermade-app.
        expect(
            screen
                .getAllByRole("button", { name: /^Open Task \d+$/ })
                .map((row) => row.getAttribute("aria-label")),
        ).toEqual([
            "Open Task 5",
            "Open Task 2",
            "Open Task 12",
            "Open Task 4",
            "Open Task 3",
            "Open Task 1",
            "Open Task 6",
        ]);
        expect(texts(screen.getAllByRole("heading", { level: 3 }))).toEqual([
            "donna",
            "fibermade-app",
        ]);
        expect(container.querySelectorAll("h4")).toHaveLength(0);
        expect(container.querySelector(".task-group__title")).toBeNull();
        expect(screen.queryAllByRole("group")).toEqual([]);
        expect(screen.queryByText("An idea")).toBeNull();
        expect(screen.queryByText("A draft")).toBeNull();
        expect(screen.queryByText("Shipped")).toBeNull();
        expect(screen.queryByText("Given up")).toBeNull();
    });

    // Task 45 AC-12, AC-13: each row's number carries its status, with a tiny label under it naming the status.
    it("marks each row with its status: the number colored by data-status, and a label naming it", async () => {
        vi.mocked(api.codeTasks).mockResolvedValue([
            task(1, "Shopify import", "ready"),
            task(2, "Lists column", "building"),
            task(3, "Wholesale order form", "review"),
            task(5, "Header icon", "blocked"),
            task(12, "Sent back", "revise"),
        ]);

        render(<TaskList onOpen={vi.fn()} />);

        await screen.findByText("Lists column");

        const marks = screen
            .getAllByRole("button", { name: /^Open Task \d+$/ })
            .map((row) => {
                const number = row.querySelector(".task-row__number")!;
                const id = row.querySelector(".task-row__id")!;

                return [
                    row.getAttribute("aria-label"),
                    number.textContent,
                    number.getAttribute("data-status"),
                    id.getAttribute("data-status"),
                    id.querySelector(".task-row__status")?.textContent,
                ];
            });

        expect(marks).toEqual([
            ["Open Task 3", "Task 3", "review", "review", "Review"],
            ["Open Task 5", "Task 5", "blocked", "blocked", "Blocked"],
            ["Open Task 2", "Task 2", "building", "building", "Building"],
            ["Open Task 12", "Task 12", "revise", "revise", "Revise"],
            ["Open Task 1", "Task 1", "ready", "ready", "Ready"],
        ]);
    });

    // Task 45 AC-11: the refresh button reloads the list, showing that it is loading until the fresh list is in.
    it("reloads the list from the refresh button, busy and disabled until the fresh list arrives", async () => {
        const user = userEvent.setup();
        let answer: (tasks: CodeTaskSummary[]) => void = () => undefined;

        vi.mocked(api.codeTasks).mockResolvedValue([
            task(2, "Lists column", "building"),
        ]);

        const { container } = render(<TaskList onOpen={vi.fn()} />);

        await screen.findByText("Lists column");

        expect(container.querySelector('[aria-busy="true"]')).toBeNull();

        vi.mocked(api.codeTasks).mockClear();
        vi.mocked(api.codeTasks).mockImplementation(
            () =>
                new Promise<CodeTaskSummary[]>((resolve) => {
                    answer = resolve;
                }),
        );

        await user.click(screen.getByRole("button", { name: "Refresh" }));

        expect(api.codeTasks).toHaveBeenCalledOnce();

        const refreshing = screen.getByRole("button", { name: "Refreshing…" });

        expect(refreshing.classList.contains("list-refresh")).toBe(true);
        expect(refreshing).toHaveProperty("disabled", true);
        expect(container.querySelector('[aria-busy="true"]')).not.toBeNull();

        answer([
            task(2, "Lists column", "review"),
            task(7, "Refresh button", "ready"),
        ]);

        expect(await screen.findByText("Refresh button")).toBeTruthy();
        await waitFor(() =>
            expect(
                screen.getByRole("button", { name: "Refresh" }),
            ).toHaveProperty("disabled", false),
        );
        expect(container.querySelector('[aria-busy="true"]')).toBeNull();
        expect(
            screen
                .getByRole("button", { name: "Open Task 2" })
                .querySelector(".task-row__number")!
                .getAttribute("data-status"),
        ).toBe("review");
    });

    // Task 38 AC-12: the PR link opens GitHub; the row opens the read-only task view.
    it("links the pull request to GitHub, and a tap on the row opens the task in the viewer", async () => {
        const user = userEvent.setup();
        const onOpen = vi.fn();
        vi.mocked(api.codeTasks).mockResolvedValue([
            task(37, "Wholesale order form", "review", "fibermade-app", {
                number: 51,
                url: "https://github.com/joshevensen/fibermade-app/pull/51",
            }),
            task(38, "Lists column", "ready"),
        ]);

        render(<TaskList onOpen={onOpen} />);

        const pull = await screen.findByRole("link", { name: "PR #51" });

        expect(pull.getAttribute("href")).toBe(
            "https://github.com/joshevensen/fibermade-app/pull/51",
        );
        expect(pull.getAttribute("target")).toBe("_blank");
        expect(screen.getAllByRole("link")).toHaveLength(1);

        const row = screen.getByRole("button", { name: "Open Task 37" });

        expect(row.textContent).toContain("Task 37");
        expect(row.textContent).toContain("Wholesale order form");

        await user.click(row);

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({
            kind: "task",
            id: 37,
        });
    });
});

describe("the Drafts list", () => {
    // Task 38 AC-12: drafts and ideas by repo; a row opens the same task view.
    it("lists drafts and ideas by repo, with no PR link, and a tap opens the task", async () => {
        const user = userEvent.setup();
        const onOpen = vi.fn();
        vi.mocked(api.codeTasks).mockResolvedValue([
            task(40, "Dyer onboarding checklist", "draft", "fibermade-app", {
                number: 60,
                url: "https://github.com/joshevensen/fibermade-app/pull/60",
            }),
            task(41, "Voice notes", "idea"),
            task(42, "Lists column", "review"),
            task(43, "Shipped", "done"),
        ]);

        const { container } = render(<DraftList onOpen={onOpen} />);

        await screen.findByText("Voice notes");

        expect(
            screen
                .getAllByRole("button", { name: /^Open Task \d+$/ })
                .map((row) => row.getAttribute("aria-label")),
        ).toEqual(["Open Task 41", "Open Task 40"]);
        expect(
            before(
                screen.getByText("donna"),
                screen.getByText("fibermade-app"),
            ),
        ).toBe(true);
        expect(screen.queryByText("Lists column")).toBeNull();
        expect(screen.queryByText("Shipped")).toBeNull();
        expect(screen.queryAllByRole("link")).toEqual([]);
        // Task 45, out of scope: Drafts has no refresh button and no status marks.
        expect(screen.queryByRole("button", { name: "Refresh" })).toBeNull();
        expect(container.querySelector(".task-row__status")).toBeNull();
        expect(container.querySelector("[data-status]")).toBeNull();

        await user.click(screen.getByRole("button", { name: "Open Task 40" }));

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({
            kind: "task",
            id: 40,
        });
    });
});

describe("the Files list", () => {
    // AC-12: kept files first, then recent; a tap opens the file in the viewer.
    it("shows kept files first, then the recent ones, and a tap opens the file", async () => {
        const user = userEvent.setup();
        const onOpen = vi.fn();
        vi.mocked(api.files).mockResolvedValue([
            file({ id: 1, name: "stripe-payouts-nov.csv" }),
            file({
                id: 2,
                name: "launch-plan.md",
                kind: "markdown",
                mime: "text/markdown",
                kept: true,
                editable: true,
                meta: { lines: 12 },
            }),
        ]);

        render(<FileList onOpen={onOpen} />);

        const kept = await screen.findByRole("region", { name: "Kept" });
        const recent = screen.getByRole("region", { name: "Recent, not kept" });

        expect(before(kept, recent)).toBe(true);
        expect(
            within(kept).getByRole("button", {
                name: "Open launch-plan.md, kept",
            }),
        ).toBeTruthy();
        expect(
            within(recent).getByRole("button", {
                name: "Open stripe-payouts-nov.csv",
            }),
        ).toBeTruthy();

        await user.click(
            within(recent).getByRole("button", {
                name: "Open stripe-payouts-nov.csv",
            }),
        );

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({ kind: "file", id: 1 });
    });
});

describe("the Files list after a delete", () => {
    // Task 45 AC-18: a file deleted from the viewer leaves the Files list.
    it("leaves out a file the thread knows was deleted", async () => {
        vi.mocked(api.files).mockResolvedValue([
            file({ id: 1, name: "stripe-payouts-nov.csv" }),
            file({
                id: 2,
                name: "vendor-notes.md",
                kind: "markdown",
                mime: "text/markdown",
            }),
        ]);
        const fileStates = new Map<number, FileState>([
            [2, { name: "vendor-notes.md", kept: false, deleted: true }],
        ]);

        render(<FileList onOpen={vi.fn()} fileStates={fileStates} />);

        expect(
            await screen.findByRole("button", {
                name: "Open stripe-payouts-nov.csv",
            }),
        ).toBeTruthy();
        expect(screen.queryByText("vendor-notes.md")).toBeNull();
    });
});

describe("an empty list", () => {
    // AC-12 and the Decisions: the old commands' wording.
    it.each([
        [
            "Projects",
            () =>
                vi.mocked(api.projects).mockResolvedValue({
                    projects: [],
                    unlinked_repositories: 0,
                }),
            () => <ProjectList />,
            "No projects yet.",
        ],
        [
            "Tasks",
            () =>
                vi
                    .mocked(api.codeTasks)
                    .mockResolvedValue([
                        task(1, "An idea", "idea"),
                        task(2, "Shipped", "done"),
                    ]),
            () => <TaskList onOpen={vi.fn()} />,
            "Nothing in flight.",
        ],
        [
            "Drafts",
            () =>
                vi
                    .mocked(api.codeTasks)
                    .mockResolvedValue([
                        task(1, "Lists column", "ready"),
                        task(2, "Shipped", "done"),
                    ]),
            () => <DraftList onOpen={vi.fn()} />,
            "No drafts or ideas.",
        ],
        [
            "Files",
            () => vi.mocked(api.files).mockResolvedValue([]),
            () => <FileList onOpen={vi.fn()} />,
            "No files yet.",
        ],
    ])("says so in %s", async (_name, answer, list, words) => {
        answer();
        render(list());

        expect(await screen.findByText(words)).toBeTruthy();
    });
});
