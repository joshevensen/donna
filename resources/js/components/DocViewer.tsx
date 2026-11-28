import { useId, useState } from 'react';
import { api } from '../api/client';
import { formatSize, momentLabel } from '../lib/files';
import { agoLabel } from '../lib/repos';
import { ChevronIcon } from './icons';
import { Markdown } from './Markdown';
import { GitHubLink, Leave, useRemote, ViewerPanel, type ViewProps } from './ViewerFrame';

/** A README can be plain text; everything else that is synced is markdown. */
function isMarkdown(path: string): boolean {
    return /\.(md|markdown)$/i.test(path);
}

/**
 * A README or a doc from a repo, as written: rendered markdown, read-only.
 * One that isn't stored (too large, or not text) says so and points at
 * GitHub. The time shown is when Donna's copy last changed, so it says
 * "synced", not "updated": she doesn't know when the commit was made.
 */
export function DocViewer({ id, active, back, timeZone, onBack, onClose }: ViewProps) {
    const remote = useRemote(() => api.document(id));
    const doc = remote.data;
    const [details, setDetails] = useState(false);
    const detailsId = useId();

    return (
        <ViewerPanel
            label={doc?.path ?? 'Doc'}
            active={active}
            back={back}
            onBack={onBack}
            onClose={onClose}
            remote={remote}
            loaded={doc !== null}
            header={
                doc !== null && (
                    <header className="viewer__header">
                        <div className="viewer__bar">
                            <Leave back={back} onBack={onBack} onClose={onClose} />
                            <h2 className="viewer__name viewer__name--path">{doc.path}</h2>
                            <GitHubLink url={doc.url} />
                        </div>
                        <p className="viewer__sub">
                            {doc.repository.name} · Read-only · synced {agoLabel(doc.updated_at, timeZone)}
                        </p>
                    </header>
                )
            }
        >
            {doc !== null && (
                <>
                    <div className="viewer__body">
                        {doc.body === null ? (
                            <p className="viewer__note">
                                {doc.skipped_reason === 'too_large' ? 'This doc is too large to show here.' : "This doc isn't text Donna can show."}{' '}
                                <a className="viewer__download" href={doc.url} target="_blank" rel="noopener noreferrer">
                                    Read it on GitHub
                                </a>
                            </p>
                        ) : (
                            <>
                                {doc.truncated && <p className="viewer__note">Only the first part is shown. The file is too large to show whole.</p>}
                                {isMarkdown(doc.path) ? (
                                    <article className="viewer__article">
                                        <Markdown text={doc.body} gfm base={doc.url} />
                                    </article>
                                ) : (
                                    <pre className="viewer__text">{doc.body}</pre>
                                )}
                            </>
                        )}
                    </div>

                    <footer className="viewer__footer">
                        <button type="button" className="viewer__details-toggle" aria-expanded={details} aria-controls={detailsId} onClick={() => setDetails((open) => !open)}>
                            <span>Details</span>
                            <ChevronIcon direction={details ? 'down' : 'up'} size={16} />
                        </button>
                        {details && (
                            <dl className="viewer__details" id={detailsId}>
                                <dt>Path</dt>
                                <dd>{doc.path}</dd>
                                <dt>Repo</dt>
                                <dd>{doc.repository.name}</dd>
                                <dt>Size</dt>
                                <dd>{formatSize(doc.size_bytes)}</dd>
                                <dt>Synced</dt>
                                <dd>{momentLabel(doc.updated_at, timeZone)}</dd>
                            </dl>
                        )}
                    </footer>
                </>
            )}
        </ViewerPanel>
    );
}
