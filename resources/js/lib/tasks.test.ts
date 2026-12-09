import { describe, expect, it } from "vitest";
import type { CodeTaskStatus, CodeTaskSummary } from "../api/types";
import { groupTasks, statusLabel } from "./tasks";

let next = 0;

function task(
    status: CodeTaskStatus,
    repository = "donna",
    title = `Task ${++next}`,
): CodeTaskSummary {
    return {
        id: next,
        label: `Task ${next}`,
        title,
        status,
        repository: { id: 1, name: repository },
        pull_request: null,
    };
}

describe("groupTasks", () => {
    it("lists only the active statuses in Tasks, and only drafts and ideas in Drafts", () => {
        const all = (
            [
                "idea",
                "draft",
                "ready",
                "building",
                "blocked",
                "review",
                "revise",
                "done",
                "dropped",
            ] as const
        ).map((status) => task(status));

        const statuses = (list: "active" | "drafts") =>
            groupTasks(all, list).flatMap((repo) =>
                repo.tasks.map((item) => item.status),
            );

        expect(statuses("active").sort()).toEqual([
            "blocked",
            "building",
            "ready",
            "review",
            "revise",
        ]);
        expect(statuses("drafts").sort()).toEqual(["draft", "idea"]);
    });

    // Task 45, AC-14: no status sub-groups; within a repo the rows run review, blocked, building with revise, ready, in queue order.
    it("groups Tasks by repo alone, ordered review, blocked, building and revise, ready, keeping the queue order inside a status", () => {
        const tasks = [
            task("ready", "fibermade", "a"),
            task("building", "donna", "b"),
            task("revise", "donna", "r"),
            task("review", "fibermade", "c"),
            task("ready", "donna", "d"),
            task("blocked", "donna", "e"),
            task("ready", "fibermade", "f"),
        ];

        expect(
            groupTasks(tasks, "active").map((repo) => [
                repo.repository,
                repo.tasks.map((item) => item.title),
            ]),
        ).toEqual([
            ["donna", ["e", "b", "r", "d"]],
            ["fibermade", ["c", "a", "f"]],
        ]);
    });

    it("groups Drafts by repo, in queue order", () => {
        const tasks = [
            task("idea", "fibermade", "a"),
            task("draft", "donna", "b"),
            task("idea", "donna", "c"),
        ];

        expect(
            groupTasks(tasks, "drafts").map((repo) => [
                repo.repository,
                repo.tasks.map((item) => item.title),
            ]),
        ).toEqual([
            ["donna", ["b", "c"]],
            ["fibermade", ["a"]],
        ]);
    });

    it("is empty when nothing belongs in the list", () => {
        expect(groupTasks([task("done"), task("draft")], "active")).toEqual([]);
        expect(groupTasks([task("ready"), task("dropped")], "drafts")).toEqual(
            [],
        );
        expect(groupTasks([], "active")).toEqual([]);
    });
});

describe("statusLabel", () => {
    // Task 45, AC-12: the tiny label under a task's number names its status.
    it.each([
        ["review", "Review"],
        ["blocked", "Blocked"],
        ["building", "Building"],
        ["revise", "Revise"],
        ["ready", "Ready"],
        ["draft", "Draft"],
        ["idea", "Idea"],
        ["done", "Done"],
        ["dropped", "Dropped"],
    ] as const)("names %s as %s", (status, label) => {
        expect(statusLabel(status)).toBe(label);
    });
});
