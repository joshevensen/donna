import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { api, fileContentUrl } from "../api/client";
import type { CodeTaskDetail } from "../api/types";
import { TaskViewer } from "./TaskViewer";

vi.mock("../api/client", async (original) => ({
    ...(await original<typeof import("../api/client")>()),
    api: { codeTask: vi.fn() },
}));

function task(overrides: Partial<CodeTaskDetail> = {}): CodeTaskDetail {
    return {
        id: 37,
        label: "Task 37",
        title: "Wholesale order form for shops",
        status: "review",
        repository: { id: 1, name: "fibermade-app" },
        pull_request: {
            number: 51,
            url: "https://github.com/joshevensen/fibermade-app/pull/51",
        },
        spec: "## Goal\n\nShops pick colorways and quantities on one page.",
        attachments: [],
        ...overrides,
    };
}

function open(shown: CodeTaskDetail, back: string | null = null) {
    vi.mocked(api.codeTask).mockResolvedValue(shown);
    const onBack = vi.fn();
    const onClose = vi.fn();
    const onOpen = vi.fn();

    render(
        <TaskViewer
            id={shown.id}
            active
            back={back}
            timeZone="America/Chicago"
            onBack={onBack}
            onClose={onClose}
            onOpen={onOpen}
        />,
    );

    return { onBack, onClose, onOpen };
}

/*
 | Task 38, AC-12: a row in Tasks or Drafts opens the task, read-only: its
 | title, "Task N · repo · status · Read-only", its pull request on GitHub
 | when there is one, then the spec as markdown. Back or Close, nothing else.
 */
describe("a task", () => {
    it("shows its title, what it is, the pull request on GitHub and the spec rendered, with only Close to press", async () => {
        const user = userEvent.setup();
        const { onClose } = open(task());

        expect(
            await screen.findByRole("heading", { name: "Goal" }),
        ).toBeTruthy();
        expect(api.codeTask).toHaveBeenCalledWith(37);
        expect(
            screen.getByRole("heading", {
                name: "Wholesale order form for shops",
            }),
        ).toBeTruthy();
        expect(
            screen.getByText("Task 37 · fibermade-app · Review · Read-only"),
        ).toBeTruthy();
        expect(
            screen.getByText(
                "Shops pick colorways and quantities on one page.",
            ),
        ).toBeTruthy();

        const pull = screen.getByRole("link", {
            name: "Open pull request 51 on GitHub",
        });

        expect(pull.getAttribute("href")).toBe(
            "https://github.com/joshevensen/fibermade-app/pull/51",
        );
        expect(pull.getAttribute("target")).toBe("_blank");
        expect(pull.textContent).toContain("PR #51");

        // Read-only: no switch, no Edit, no field.
        expect(
            screen
                .getAllByRole("button")
                .map(
                    (button) =>
                        button.getAttribute("aria-label") ?? button.textContent,
                ),
        ).toEqual(["Close"]);
        expect(screen.queryByRole("switch")).toBeNull();
        expect(screen.queryByRole("textbox")).toBeNull();

        await user.click(screen.getByRole("button", { name: "Close" }));

        expect(onClose).toHaveBeenCalledOnce();
    });

    it("has no pull request link for a draft, and goes Back to what it was opened over", async () => {
        const user = userEvent.setup();
        const { onBack } = open(
            task({
                id: 40,
                label: "Task 40",
                title: "Dyer onboarding checklist",
                status: "draft",
                pull_request: null,
            }),
            "Drafts",
        );

        expect(
            await screen.findByText(
                "Task 40 · fibermade-app · Draft · Read-only",
            ),
        ).toBeTruthy();
        expect(screen.queryByRole("link", { name: /pull request/ })).toBeNull();

        await user.click(
            screen.getByRole("button", { name: "Back to Drafts" }),
        );

        expect(onBack).toHaveBeenCalledOnce();
    });
});

/*
 | Task 44, AC-7, AC-8: below the spec, what was sent to the task. Images are
 | thumbnails that open the original; anything else is its name, which opens
 | it read-only in the viewer. No attachments, no section.
 */
describe("a task's attachments", () => {
    it("shows images as thumbnails that open the original, and other files as names that open in the viewer", async () => {
        const user = userEvent.setup();
        const { onOpen } = open(
            task({
                attachments: [
                    {
                        id: 81,
                        name: "home.html",
                        kind: "html",
                        attached_as: "mockup",
                    },
                    {
                        id: 82,
                        name: "home-empty.png",
                        kind: "image",
                        attached_as: "screenshot",
                    },
                    {
                        id: 83,
                        name: "note.md",
                        kind: "markdown",
                        attached_as: "note",
                    },
                    {
                        id: 84,
                        name: "built.png",
                        kind: "image",
                        attached_as: "result",
                    },
                ],
            }),
        );

        expect(
            await screen.findByRole("heading", { name: "Attachments" }),
        ).toBeTruthy();
        // The spec is still shown as before.
        expect(screen.getByRole("heading", { name: "Goal" })).toBeTruthy();

        for (const [id, name] of [
            [82, "home-empty.png"],
            [84, "built.png"],
        ] as const) {
            const thumbnail = screen.getByRole("img", { name });

            expect(thumbnail.getAttribute("src")).toBe(
                fileContentUrl(id, "preview"),
            );
            expect(thumbnail.closest("a")?.getAttribute("href")).toBe(
                fileContentUrl(id),
            );
        }

        expect(
            screen.queryByRole("button", { name: "home-empty.png" }),
        ).toBeNull();

        await user.click(screen.getByRole("button", { name: "home.html" }));
        await user.click(screen.getByRole("button", { name: "note.md" }));

        expect(onOpen.mock.calls).toEqual([
            [{ kind: "attachment", id: 81 }, "Task 37"],
            [{ kind: "attachment", id: 83 }, "Task 37"],
        ]);
    });

    it("has no Attachments section when nothing was sent to the task", async () => {
        open(task({ attachments: [] }));

        expect(
            await screen.findByRole("heading", { name: "Goal" }),
        ).toBeTruthy();
        expect(screen.queryByText("Attachments")).toBeNull();
    });

    it("still shows the attachments when the task has no spec, as when its spec was deleted", async () => {
        open(
            task({
                spec: null,
                attachments: [
                    {
                        id: 82,
                        name: "home-empty.png",
                        kind: "image",
                        attached_as: "screenshot",
                    },
                ],
            }),
        );

        expect(
            await screen.findByText("This task has no spec yet."),
        ).toBeTruthy();
        expect(
            screen.getByRole("heading", { name: "Attachments" }),
        ).toBeTruthy();
        expect(
            screen
                .getByRole("img", { name: "home-empty.png" })
                .getAttribute("src"),
        ).toBe(fileContentUrl(82, "preview"));
    });
});
