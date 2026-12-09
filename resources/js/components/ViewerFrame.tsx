import { type ReactNode, useCallback, useEffect, useRef, useState } from 'react';
import { ApiError } from '../api/client';
import { ChevronIcon, CloseIcon, ExternalIcon } from './icons';

/*
 | What the repo, issue, pull request and doc views share: the panel itself
 | (a sheet on a phone, the right half beside the chat from 768px), the way
 | out of it, and what it says while loading or when the thing is gone. All
 | of them are read-only: what they show is GitHub's, synced into Donna.
 */

/** What every one of those views is given by the page that holds the stack. */
export interface ViewProps {
    id: number;
    /** On top of the stack. A view under another stays mounted, hidden, so going back finds it as it was. */
    active: boolean;
    /** The name of the view under this one, when there is one: it gets Back instead of Close. */
    back: string | null;
    timeZone: string;
    onBack: () => void;
    onClose: () => void;
}

export interface Remote<T> {
    data: T | null;
    /** Gone from GitHub (a 404), or the server couldn't be reached. */
    problem: 'missing' | 'unreachable' | null;
    /** A fetch, the first or a retry, is in flight. What was shown stays until it is in. */
    loading: boolean;
    retry: () => void;
}

/** Fetch something once for a view, and say plainly when it can't be had. */
export function useRemote<T>(fetcher: () => Promise<T>): Remote<T> {
    const [data, setData] = useState<T | null>(null);
    const [problem, setProblem] = useState<Remote<T>['problem']>(null);
    const [loading, setLoading] = useState(true);
    const alive = useRef(true);

    // The fetcher is made fresh each render; the view is keyed by what it shows, so the first one is the right one.
    const first = useRef(fetcher);

    const load = useCallback(() => {
        setProblem(null);
        setLoading(true);

        first
            .current()
            .then((fresh) => alive.current && setData(fresh))
            .catch((error) => alive.current && setProblem(error instanceof ApiError && error.status === 404 ? 'missing' : 'unreachable'))
            .finally(() => alive.current && setLoading(false));
    }, []);

    useEffect(() => {
        alive.current = true;
        load();

        return () => {
            alive.current = false;
        };
    }, [load]);

    return { data, problem, loading, retry: load };
}

/** The way out, top left: Back when this was opened from another view, Close when it was opened from the chat. */
export function Leave({ back, onBack, onClose }: Pick<ViewProps, 'back' | 'onBack' | 'onClose'>) {
    return back !== null ? (
        <button type="button" className="viewer__close viewer__back" aria-label={`Back to ${back}`} onClick={onBack}>
            <ChevronIcon direction="left" size={20} />
        </button>
    ) : (
        <button type="button" className="viewer__close" aria-label="Close" onClick={onClose}>
            <CloseIcon size={20} />
        </button>
    );
}

/** The one thing these views offer besides reading: the same thing on GitHub, in a new tab. */
export function GitHubLink({ url }: { url: string | null }) {
    if (url === null) {
        return null;
    }

    return (
        <a className="viewer__github" href={url} target="_blank" rel="noopener noreferrer" aria-label="Open on GitHub">
            GitHub
            <ExternalIcon size={14} />
        </a>
    );
}

interface PanelProps extends Pick<ViewProps, 'active' | 'back' | 'onBack' | 'onClose'> {
    /** What a screen reader calls the panel. */
    label: string;
    remote: Pick<Remote<unknown>, 'problem' | 'retry'>;
    /** Whether there is something to draw yet. */
    loaded: boolean;
    /** The header once loaded: the bar, and whatever sits under it. */
    header: ReactNode;
    /** What to say when it is gone (a 404). Most of these views show GitHub's things. */
    missingText?: string;
    children: ReactNode;
}

export function ViewerPanel({ label, active, back, onBack, onClose, remote, loaded, header, missingText = 'This is no longer on GitHub.', children }: PanelProps) {
    const panel = useRef<HTMLElement>(null);

    // Opening it, or coming back to it, moves focus here so the keyboard and a screen reader follow.
    useEffect(() => {
        if (active) {
            panel.current?.focus({ preventScroll: true });
        }
    }, [active]);

    // Escape leaves the way the top-left button does.
    useEffect(() => {
        if (!active) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !event.defaultPrevented) {
                (back !== null ? onBack : onClose)();
            }
        };

        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [active, back, onBack, onClose]);

    const missing = remote.problem === 'missing';

    return (
        <section className="viewer" data-mode="read" ref={panel} tabIndex={-1} aria-label={label} hidden={!active}>
            <div className="viewer__status-bar" />

            {loaded && !missing ? (
                header
            ) : (
                <header className="viewer__header">
                    <div className="viewer__bar">
                        <Leave back={back} onBack={onBack} onClose={onClose} />
                    </div>
                </header>
            )}

            {missing ? (
                <div className="viewer__notice">
                    <p>{missingText}</p>
                    <button type="button" className="button" onClick={back !== null ? onBack : onClose}>
                        {back !== null ? 'Back' : 'Close'}
                    </button>
                </div>
            ) : !loaded ? (
                remote.problem === 'unreachable' ? (
                    <div className="viewer__notice" role="alert">
                        <p>Couldn&rsquo;t open this. Check your connection.</p>
                        <button type="button" className="button" onClick={remote.retry}>
                            Try again
                        </button>
                    </div>
                ) : (
                    <div className="viewer__body" aria-busy="true" />
                )
            ) : (
                children
            )}
        </section>
    );
}
