import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { api } from "../api/client";
import type {
    CodeTaskStatus,
    CodeTaskSummary,
    FileItem,
    ProjectSummary,
} from "../api/types";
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
    // AC-10: cards grouped Active, Parked, Proposed, each with its summary, its repos as labels and its counts.
    it("groups the cards Active, Parked, Proposed, each with its summary, repos and counts of tasks and drafts", async () => {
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
                        { id: 1, name: "fibermade-app" },
                        { id: 2, name: "fibermade-website" },
                    ],
                    task_count: 3,
                    draft_count: 1,
                }),
                project({
                    id: 3,
                    name: "Storyrift",
                    status: "parked",
                    tier: "fun",
                }),
                project({
                    id: 2,
                    name: "Donna",
                    repositories: [{ id: 3, name: "donna" }],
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

        const fibermade = container.querySelector(".project-card")!;

        expect(
            within(fibermade as HTMLElement).getByText(
                "The marketplace for indie dyers. Six dyers live by launch.",
            ),
        ).toBeTruthy();
        expect(
            texts([...fibermade.querySelectorAll(".project-card__repo")]),
        ).toEqual(["fibermade-app", "fibermade-website"]);
        expect(
            within(fibermade as HTMLElement).getByText("3 tasks · 1 draft"),
        ).toBeTruthy();
        expect(screen.getByText("1 task · 2 drafts")).toBeTruthy();
        expect(screen.getAllByText("No tasks · no drafts")).toHaveLength(2);
    });

    // AC-10: no group for repos in no project, and tapping a card does nothing.
    it('has no "Not in a project" group, and no card is something to tap', async () => {
        vi.mocked(api.projects).mockResolvedValue({
            projects: [
                project({ repositories: [{ id: 1, name: "fibermade-app" }] }),
            ],
            unlinked_repositories: 2,
        });

        const { container } = render(<ProjectList />);

        await screen.findByText("Fibermade");

        expect(screen.queryByText(/Not in a project/)).toBeNull();
        expect(screen.queryByText(/in a project\./)).toBeNull();
        expect(container.querySelectorAll(".project-card")).toHaveLength(1);
        expect(screen.queryAllByRole("button")).toEqual([]);
        expect(screen.queryAllByRole("link")).toEqual([]);
    });
});

describe("the Tasks list", () => {
    // AC-12: by repo, then Review, Blocked, Building, Ready, each row its number, its title and its PR link.
    it("groups what is in flight by repo, then review, blocked, building, ready, leaving drafts and finished work out", async () => {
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

        render(<TaskList onOpen={vi.fn()} />);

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
        expect(
            before(
                screen.getByText("donna"),
                screen.getByText("fibermade-app"),
            ),
        ).toBe(true);
        expect(
            before(screen.getByText("Blocked"), screen.getByText("Building")),
        ).toBe(true);
        expect(
            before(
                screen.getByText("Building"),
                screen.getAllByText("Ready")[0]!,
            ),
        ).toBe(true);
        expect(screen.getByText("Review")).toBeTruthy();
        expect(screen.queryByText("An idea")).toBeNull();
        expect(screen.queryByText("A draft")).toBeNull();
        expect(screen.queryByText("Shipped")).toBeNull();
        expect(screen.queryByText("Given up")).toBeNull();
    });

    // AC-12: the PR link opens GitHub; the row opens the read-only task view.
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
    // AC-12: drafts and ideas by repo; a row opens the same task view.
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

        render(<DraftList onOpen={onOpen} />);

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

        render(<FileList onOpen={onOpen} timeZone="America/Chicago" />);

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

describe("an empty list", () => {
    // AC-12 and the Decisions: the old commands' wording.
    it.each([
        [
            "Projects",
            () =>
                vi
                    .mocked(api.projects)
                    .mockResolvedValue({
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
            () => <FileList onOpen={vi.fn()} timeZone="America/Chicago" />,
            "No files yet.",
        ],
    ])("says so in %s", async (_name, answer, list, words) => {
        answer();
        render(list());

        expect(await screen.findByText(words)).toBeTruthy();
    });
});
