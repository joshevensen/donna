import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { api } from "../api/client";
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
        ...overrides,
    };
}

function open(shown: CodeTaskDetail, back: string | null = null) {
    vi.mocked(api.codeTask).mockResolvedValue(shown);
    const onBack = vi.fn();
    const onClose = vi.fn();

    render(
        <TaskViewer
            id={shown.id}
            active
            back={back}
            timeZone="America/Chicago"
            onBack={onBack}
            onClose={onClose}
        />,
    );

    return { onBack, onClose };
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
