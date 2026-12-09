import { describe, expect, it } from "vitest";
import type { ProjectStatus, ProjectSummary } from "../api/types";
import { groupProjects, projectCounts } from "./projects";

/* Task 38, AC-10: what a project card says, and how the Projects list groups them. */

describe("projectCounts", () => {
    it.each([
        [3, 1, "3 tasks · 1 draft"],
        [1, 2, "1 task · 2 drafts"],
        [0, 1, "No tasks · 1 draft"],
        [2, 0, "2 tasks · no drafts"],
        [0, 0, "No tasks · no drafts"],
    ])("says %i tasks and %i drafts as %j", (task_count, draft_count, line) => {
        expect(projectCounts({ task_count, draft_count })).toBe(line);
    });
});

function project(
    id: number,
    name: string,
    status: ProjectStatus,
): ProjectSummary {
    return {
        id,
        name,
        tier: null,
        status,
        owner: null,
        repositories: [],
        open_issues: 0,
        open_issues_with_pr: 0,
        pull_requests: [],
        summary: null,
        task_count: 0,
        draft_count: 0,
    };
}

describe("groupProjects", () => {
    it("groups Active, Parked, Proposed in that order, keeping the order the server sent within each", () => {
        const groups = groupProjects([
            project(1, "Garage gym", "proposed"),
            project(2, "Storyrift", "parked"),
            project(3, "Donna", "active"),
            project(4, "Fibermade", "active"),
        ]);

        expect(
            groups.map((group) => [
                group.status,
                group.title,
                group.projects.map((listed) => listed.name),
            ]),
        ).toEqual([
            ["active", "Active", ["Donna", "Fibermade"]],
            ["parked", "Parked", ["Storyrift"]],
            ["proposed", "Proposed", ["Garage gym"]],
        ]);
    });

    it("leaves out a group with no project in it", () => {
        expect(
            groupProjects([
                project(1, "Garage gym", "proposed"),
                project(2, "Donna", "active"),
            ]).map((group) => group.title),
        ).toEqual(["Active", "Proposed"]);
        expect(groupProjects([])).toEqual([]);
    });
});
