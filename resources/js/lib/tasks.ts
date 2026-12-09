import type { CodeTaskStatus, CodeTaskSummary } from '../api/types';

/*
 | What the Tasks and Drafts lists show, and in what order. The server sends every
 | task; which ones show, and how they group, is decided here.
 */

export type TaskList = 'active' | 'drafts';

/** The statuses Tasks shows, what needs Josh first. A task sent back for changes is being built again, so it sits with building. */
const ACTIVE_ORDER: CodeTaskStatus[][] = [['review'], ['blocked'], ['building', 'revise'], ['ready']];

const DRAFT_ORDER: CodeTaskStatus[][] = [['draft', 'idea']];

const STATUS_LABELS: Record<CodeTaskStatus, string> = {
    review: 'Review',
    blocked: 'Blocked',
    building: 'Building',
    revise: 'Revise',
    ready: 'Ready',
    draft: 'Draft',
    idea: 'Idea',
    done: 'Done',
    dropped: 'Dropped',
};

export interface RepoTasks {
    repository: string;
    tasks: CodeTaskSummary[];
}

/** The word a task's status is shown as. */
export function statusLabel(status: CodeTaskStatus): string {
    return STATUS_LABELS[status];
}

/**
 * The tasks of one list, by repo (A to Z). Within a repo, Tasks runs review,
 * blocked, building (with revise), ready; inside a status, and in Drafts, they
 * keep the order they came in, which is the queue's. Empty when there is
 * nothing to list.
 */
export function groupTasks(tasks: CodeTaskSummary[], list: TaskList): RepoTasks[] {
    const order = list === 'active' ? ACTIVE_ORDER : DRAFT_ORDER;
    const repositories = [...new Set(tasks.map((task) => task.repository.name))].sort((a, b) => a.localeCompare(b));

    return repositories
        .map((repository) => ({
            repository,
            tasks: order.flatMap((statuses) => tasks.filter((task) => task.repository.name === repository && statuses.includes(task.status))),
        }))
        .filter((repo) => repo.tasks.length > 0);
}
