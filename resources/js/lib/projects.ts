import type { ProjectStatus, ProjectSummary } from '../api/types';

/*
 | How the Projects list groups its cards, and what a card says about the
 | project's tasks. Formatting of what the server counted; nothing more.
 */

type GroupTitle = 'Active' | 'Parked' | 'Proposed';

const STATUS_GROUPS: { status: ProjectStatus; title: GroupTitle }[] = [
    { status: 'active', title: 'Active' },
    { status: 'parked', title: 'Parked' },
    { status: 'proposed', title: 'Proposed' },
];

export interface ProjectGroup {
    status: ProjectStatus;
    title: GroupTitle;
    projects: ProjectSummary[];
}

/** The projects under Active, Parked and Proposed, each in the order the server sent them. A group with none is left out. */
export function groupProjects(projects: ProjectSummary[]): ProjectGroup[] {
    return STATUS_GROUPS.map((group) => ({ ...group, projects: projects.filter((project) => project.status === group.status) })).filter(
        (group) => group.projects.length > 0,
    );
}

function counted(count: number, one: string, none: string): string {
    return count === 0 ? none : `${count} ${one}${count === 1 ? '' : 's'}`;
}

/** A card's last line: "3 tasks · 1 draft", "No tasks · no drafts". */
export function projectCounts(project: Pick<ProjectSummary, 'task_count' | 'draft_count'>): string {
    return `${counted(project.task_count, 'task', 'No tasks')} · ${counted(project.draft_count, 'draft', 'no drafts')}`;
}
