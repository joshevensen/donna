import type { CodeTaskStatus, CodeTaskSummary } from '../api/types';

/*
 | What `/tasks` and `/drafts` list, and in what order. The server sends every
 | task; which ones show, and how they group, is decided here.
 */

export type TaskList = 'active' | 'drafts';

/** The statuses `/tasks` shows, what needs Josh first. A task sent back for changes is being built again, so it sits with building. */
const ACTIVE_ORDER: { title: string; statuses: CodeTaskStatus[] }[] = [
    { title: 'Review', statuses: ['review'] },
    { title: 'Blocked', statuses: ['blocked'] },
    { title: 'Building', statuses: ['building', 'revise'] },
    { title: 'Ready', statuses: ['ready'] },
];

const DRAFT_STATUSES: CodeTaskStatus[] = ['draft', 'idea'];

export interface TaskGroup {
    /** The status heading; null for `/drafts`, which is grouped by repo only. */
    title: string | null;
    tasks: CodeTaskSummary[];
}

export interface RepoTasks {
    repository: string;
    groups: TaskGroup[];
}

/**
 * The tasks of one list, by repo (A to Z), then by status. Within a group
 * they keep the order they came in, which is the queue's. Empty when there
 * is nothing to list.
 */
export function groupTasks(tasks: CodeTaskSummary[], list: TaskList): RepoTasks[] {
    const sections = list === 'active' ? ACTIVE_ORDER : [{ title: null, statuses: DRAFT_STATUSES }];
    const repositories = [...new Set(tasks.map((task) => task.repository.name))].sort((a, b) => a.localeCompare(b));

    return repositories
        .map((repository) => ({
            repository,
            groups: sections
                .map(({ title, statuses }) => ({
                    title,
                    tasks: tasks.filter((task) => task.repository.name === repository && statuses.includes(task.status)),
                }))
                .filter((group) => group.tasks.length > 0),
        }))
        .filter((repo) => repo.groups.length > 0);
}
