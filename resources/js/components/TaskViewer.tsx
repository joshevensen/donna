import { useId } from 'react';
import { api, fileContentUrl } from '../api/client';
import type { CodeTaskStatus, TaskAttachment } from '../api/types';
import type { ViewTarget } from '../lib/viewing';
import { ExternalIcon } from './icons';
import { Markdown } from './Markdown';
import { Leave, useRemote, ViewerPanel, type ViewProps } from './ViewerFrame';

/** A status as the task view says it: "Review", "Building". */
function statusWord(status: CodeTaskStatus): string {
    return `${status.charAt(0).toUpperCase()}${status.slice(1)}`;
}

/**
 * A Code Task, read-only, opened from a row in Tasks or Drafts: its title,
 * what it is ("Task 37 · donna · Building · Read-only"), its pull request on
 * GitHub once it has one, then its spec rendered, then what was sent to it.
 * Back or Close and nothing else: changing a task happens in the chat.
 */
export function TaskViewer({ id, active, back, onBack, onClose, onOpen }: ViewProps & { onOpen: (target: ViewTarget, from: string) => void }) {
    const remote = useRemote(() => api.codeTask(id));
    const task = remote.data;

    return (
        <ViewerPanel
            label={task?.label ?? 'Task'}
            active={active}
            back={back}
            onBack={onBack}
            onClose={onClose}
            remote={remote}
            loaded={task !== null}
            header={
                task !== null && (
                    <header className="viewer__header">
                        <div className="viewer__bar">
                            <Leave back={back} onBack={onBack} onClose={onClose} />
                            <h2 className="viewer__name">{task.title}</h2>
                            {task.pull_request !== null && (
                                <a
                                    className="viewer__github"
                                    href={task.pull_request.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label={`Open pull request ${task.pull_request.number} on GitHub`}
                                >
                                    PR #{task.pull_request.number}
                                    <ExternalIcon size={14} />
                                </a>
                            )}
                        </div>
                        <p className="viewer__sub">
                            {task.label} · {task.repository.name} · {statusWord(task.status)} · Read-only
                        </p>
                    </header>
                )
            }
        >
            {task !== null && (
                <div className="viewer__body">
                    {task.spec === null || task.spec.trim() === '' ? (
                        <p className="viewer__note">This task has no spec yet.</p>
                    ) : (
                        <article className="viewer__article">
                            <Markdown text={task.spec} gfm />
                        </article>
                    )}
                    {task.attachments.length > 0 && <Attachments attachments={task.attachments} onOpen={(target) => onOpen(target, task.label)} />}
                </div>
            )}
        </ViewerPanel>
    );
}

/**
 * What was sent to the task, as sent. Images are thumbnails that open the
 * original in a new tab; anything else is its name, opened read-only over
 * the task.
 */
function Attachments({ attachments, onOpen }: { attachments: TaskAttachment[]; onOpen: (target: ViewTarget) => void }) {
    const images = attachments.filter((attachment) => attachment.kind === 'image');
    const others = attachments.filter((attachment) => attachment.kind !== 'image');
    const titleId = useId();

    return (
        <section className="task-attachments" aria-labelledby={titleId}>
            <h3 className="task-attachments__title" id={titleId}>
                Attachments
            </h3>
            {images.length > 0 && (
                <ul className="task-attachments__images">
                    {images.map((image) => (
                        <li key={image.id}>
                            <a className="task-attachments__thumbnail" href={fileContentUrl(image.id)} target="_blank" rel="noopener">
                                <img src={fileContentUrl(image.id, 'preview')} alt={image.name} loading="lazy" decoding="async" />
                            </a>
                        </li>
                    ))}
                </ul>
            )}
            {others.length > 0 && (
                <ul className="task-attachments__files">
                    {others.map((file) => (
                        <li key={file.id}>
                            <button type="button" className="work-link task-attachments__file" onClick={() => onOpen({ kind: 'attachment', id: file.id })}>
                                {file.name}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
