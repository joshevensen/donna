import { type ReactNode, useId } from 'react';
import { api } from '../api/client';
import type { CodeTaskSummary, FileItem } from '../api/types';
import { type FileState, withState } from '../lib/files';
import { groupProjects, projectCounts } from '../lib/projects';
import { groupTasks, statusLabel, type TaskList as TaskListName } from '../lib/tasks';
import type { ViewTarget } from '../lib/viewing';
import { FileCard } from './FileCard';
import { RetryIcon } from './icons';
import { type Remote, useRemote } from './ViewerFrame';

/*
 | The four read-only lists beside the chat, or under the tab bar on a
 | phone: Projects, Tasks, Drafts and Files. Each fetches what it shows when
 | it is shown, so a tab opened again is fresh. Nothing here writes, and
 | nothing calls a model.
 */

export type ListName = 'projects' | 'tasks' | 'drafts' | 'files';

export const LISTS: { name: ListName; title: string }[] = [
    { name: 'projects', title: 'Projects' },
    { name: 'tasks', title: 'Tasks' },
    { name: 'drafts', title: 'Drafts' },
    { name: 'files', title: 'Files' },
];

/** What a list shows before it has anything, or when it couldn't get it. */
function Fetched<T>({ remote, children }: { remote: Remote<T>; children: (data: T) => ReactNode }) {
    if (remote.data !== null) {
        return children(remote.data);
    }

    if (remote.problem !== null) {
        return (
            <div className="side__empty" role="alert">
                <p>Couldn&rsquo;t get this. Check your connection.</p>
                <button type="button" className="button button--quiet" onClick={remote.retry}>
                    Try again
                </button>
            </div>
        );
    }

    return <div aria-busy="true" />;
}

function Empty({ children }: { children: ReactNode }) {
    return <p className="side__empty">{children}</p>;
}

/**
 * Project cards under Active, Parked and Proposed, two to a row where the
 * list is wide enough: the name, the repos as tags that open them on GitHub,
 * and how many tasks and drafts it has. The card itself isn't a button:
 * only its tags are links.
 */
export function ProjectList() {
    const remote = useRemote(() => api.projects());

    return (
        <Fetched remote={remote}>
            {({ projects }) =>
                projects.length === 0 ? (
                    <Empty>No projects yet.</Empty>
                ) : (
                    <div className="file-listing">
                        {groupProjects(projects).map((group) => (
                            <section key={group.status} className="file-listing__group" aria-label={group.title}>
                                <h3 className="file-listing__title">{group.title}</h3>
                                <div className="project-grid">
                                    {group.projects.map((project) => (
                                        <div key={project.id} className="project-card">
                                            <span className="project-card__name">{project.name}</span>
                                            {project.repositories.length > 0 && (
                                                <span className="project-card__repos">
                                                    {project.repositories.map((repo) => (
                                                        <a key={repo.id} className="project-card__repo" href={repo.url} target="_blank" rel="noopener noreferrer">
                                                            {repo.name}
                                                        </a>
                                                    ))}
                                                </span>
                                            )}
                                            <span className="project-card__counts">{projectCounts(project)}</span>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                )
            }
        </Fetched>
    );
}

/** What is in flight: by repo, review first, then blocked, building and ready. It can be refreshed in place. */
export function TaskList({ onOpen }: { onOpen: (target: ViewTarget) => void }) {
    return <Tasks list="active" empty="Nothing in flight." onOpen={onOpen} />;
}

/** Drafts and ideas, by repo. */
export function DraftList({ onOpen }: { onOpen: (target: ViewTarget) => void }) {
    return <Tasks list="drafts" empty="No drafts or ideas." onOpen={onOpen} />;
}

/**
 * A heading per repo, and a row per task with its number and title that
 * opens the task. In Tasks a row's number is colored by its status, with
 * the status named under it, and links its pull request on GitHub once it
 * has one; a refresh button above asks for the list again, keeping what is
 * shown until the fresh one is in. The repo isn't repeated on a row.
 */
function Tasks({ list, empty, onOpen }: { list: TaskListName; empty: string; onOpen: (target: ViewTarget) => void }) {
    const remote = useRemote(() => api.codeTasks());
    const active = list === 'active';

    return (
        <Fetched remote={remote}>
            {(tasks) => {
                const repos = groupTasks(tasks, list);

                return (
                    <div className="task-panel" aria-busy={active && remote.loading ? true : undefined}>
                        {active && (
                            <div className="list-toolbar">
                                {remote.problem !== null && !remote.loading && (
                                    <span className="list-toolbar__error" role="alert">
                                        Couldn&rsquo;t refresh.
                                    </span>
                                )}
                                <button type="button" className="list-refresh" disabled={remote.loading} onClick={remote.retry}>
                                    <RetryIcon size={14} />
                                    {remote.loading ? 'Refreshing…' : 'Refresh'}
                                </button>
                            </div>
                        )}
                        {repos.length === 0 ? (
                            <Empty>{empty}</Empty>
                        ) : (
                            <div className="file-listing">
                                {repos.map((repo) => (
                                    <section key={repo.repository} className="file-listing__group" aria-label={repo.repository}>
                                        <h3 className="file-listing__title">{repo.repository}</h3>
                                        <ul className="task-list">
                                            {repo.tasks.map((task) => (
                                                <TaskRow key={task.id} task={task} marked={active} onOpen={onOpen} />
                                            ))}
                                        </ul>
                                    </section>
                                ))}
                            </div>
                        )}
                    </div>
                );
            }}
        </Fetched>
    );
}

/** `marked`: the Tasks list, where a row shows its status and its pull request. */
function TaskRow({ task, marked, onOpen }: { task: CodeTaskSummary; marked: boolean; onOpen: (target: ViewTarget) => void }) {
    // The row is named for what it opens; its title is read after that, as its description.
    const title = useId();

    return (
        <li className="task-row">
            <button type="button" className="task-row__open" aria-label={`Open ${task.label}`} aria-describedby={title} onClick={() => onOpen({ kind: 'task', id: task.id })}>
                {marked ? (
                    <span className="task-row__id" data-status={task.status}>
                        <span className="task-row__number" data-status={task.status}>
                            {task.label}
                        </span>
                        <span className="task-row__status">{statusLabel(task.status)}</span>
                    </span>
                ) : (
                    <span className="task-row__number">{task.label}</span>
                )}
                <span className="task-row__title" id={title}>
                    {task.title}
                </span>
            </button>
            {marked && task.pull_request !== null && (
                <a className="task-row__pr" href={task.pull_request.url} target="_blank" rel="noopener noreferrer">
                    PR #{task.pull_request.number}
                </a>
            )}
        </li>
    );
}

/**
 * The files, kept ones first, then the ones only used lately. Which group a
 * file is in follows the keep switch, and a deleted one is left out: what
 * the thread has heard since the list was fetched is laid over it. A card opens the file in the viewer.
 */
export function FileList({
    onOpen,
    fileStates,
}: {
    onOpen: (target: ViewTarget) => void;
    /** The latest known name, keep and deleted state of each file. */
    fileStates?: ReadonlyMap<number, FileState>;
}) {
    const remote = useRemote(() => api.files());

    return (
        <Fetched remote={remote}>
            {(fetched: FileItem[]) => {
                // A file deleted from the viewer since the list was fetched is gone from it.
                const files = fetched.map((file) => withState(file, fileStates)).filter((file) => !file.deleted);

                if (files.length === 0) {
                    return <Empty>No files yet.</Empty>;
                }

                const groups = [
                    { title: 'Kept', files: files.filter((file) => file.kept) },
                    { title: 'Recent, not kept', files: files.filter((file) => !file.kept) },
                ].filter((group) => group.files.length > 0);

                return (
                    <div className="file-listing">
                        {groups.map((group) => (
                            <section key={group.title} className="file-listing__group" aria-label={group.title}>
                                <h3 className="file-listing__title">{group.title}</h3>
                                {group.files.map((file) => (
                                    <FileCard key={file.id} file={file} surface="raised" onOpen={(id) => onOpen({ kind: 'file', id })} />
                                ))}
                            </section>
                        ))}
                    </div>
                );
            }}
        </Fetched>
    );
}
