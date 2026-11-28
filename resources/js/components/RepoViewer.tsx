import { useId, useState } from 'react';
import { api } from '../api/client';
import type { ClosedWork, IssueListItem, PullRequestListItem, RepositoryDetail } from '../api/types';
import { milestoneLabel, pullRequestStateWord, pushedLabel, trackedProject } from '../lib/repos';
import type { ViewTarget } from '../lib/viewing';
import { CiChip } from './Ci';
import { FileIcon, MilestoneIcon } from './icons';
import { GitHubLink, Leave, useRemote, ViewerPanel, type ViewProps } from './ViewerFrame';

type Tab = 'docs' | 'issues' | 'pulls';

interface Props extends ViewProps {
    /** Open one of the repo's docs, issues or pull requests over it. */
    onOpen: (target: ViewTarget, from: string) => void;
}

/**
 * One repo, read-only: its docs, its open issues grouped by milestone, and
 * its open pull requests with their CI. Closed ones are fetched when asked
 * for, a page at a time.
 */
export function RepoViewer({ id, active, back, timeZone, onBack, onClose, onOpen }: Props) {
    const remote = useRemote(() => api.repository(id));
    const repo = remote.data;
    const [tab, setTab] = useState<Tab>('issues');
    const tabs = useId();

    // Closed issues and pull requests arrive together, a page at a time; each tab shows its own once asked.
    const [closed, setClosed] = useState<ClosedWork | null>(null);
    const [showing, setShowing] = useState({ issues: false, pulls: false });
    const [fetching, setFetching] = useState(false);
    const [failed, setFailed] = useState(false);

    const loadClosed = (page: number) => {
        setFetching(true);
        setFailed(false);

        api.repository(id, page)
            .then((fresh) => {
                const more = fresh.closed ?? { issues: [], pull_requests: [], next_page: null };

                setClosed((have) =>
                    have === null || page === 1
                        ? more
                        : { issues: [...have.issues, ...more.issues], pull_requests: [...have.pull_requests, ...more.pull_requests], next_page: more.next_page },
                );
            })
            .catch(() => setFailed(true))
            .finally(() => setFetching(false));
    };

    const showClosed = (which: 'issues' | 'pulls') => {
        setShowing((current) => ({ ...current, [which]: true }));

        if (closed === null) {
            loadClosed(1);
        }
    };

    const open = (target: ViewTarget) => onOpen(target, repo?.name ?? 'the repo');

    const openIssues = repo?.issue_groups.reduce((count, group) => count + group.issues.length, 0) ?? 0;
    const project = repo === null ? null : trackedProject(repo);

    const tabList: { key: Tab; label: string; count: number }[] = [
        { key: 'docs', label: 'Docs', count: repo?.documents.length ?? 0 },
        { key: 'issues', label: 'Issues', count: openIssues },
        { key: 'pulls', label: 'Pull requests', count: repo?.pull_requests.length ?? 0 },
    ];

    /** The button that brings in closed ones, then the next page of them, with what went wrong if it did. */
    const closedControls = (which: 'issues' | 'pulls', noun: string) => (
        <>
            {failed && showing[which] && (
                <p className="work-empty" role="alert">
                    Couldn&rsquo;t get the closed ones. Check your connection.
                </p>
            )}
            {!showing[which] || (closed === null && !fetching) ? (
                <button type="button" className="work-more" onClick={() => showClosed(which)}>
                    Show closed {noun}
                </button>
            ) : closed === null ? (
                <p className="work-empty" role="status">
                    Loading…
                </p>
            ) : closed.next_page !== null ? (
                <button type="button" className="work-more" disabled={fetching} onClick={() => loadClosed(closed.next_page!)}>
                    {fetching ? 'Loading…' : 'Show more'}
                </button>
            ) : null}
        </>
    );

    return (
        <ViewerPanel
            label={repo?.name ?? 'Repo'}
            active={active}
            back={back}
            onBack={onBack}
            onClose={onClose}
            remote={remote}
            loaded={repo !== null}
            header={
                repo !== null && (
                    <header className="viewer__header viewer__header--tabs">
                        <div className="viewer__bar">
                            <Leave back={back} onBack={onBack} onClose={onClose} />
                            <h2 className="viewer__name">{repo.name}</h2>
                            <GitHubLink url={repo.url} />
                        </div>
                        <p className="viewer__sub">{[project?.name, repo.private ? 'Private' : 'Public', pushedLabel(repo.pushed_at, timeZone)].filter(Boolean).join(' · ')}</p>
                        <div className="tabs" role="tablist" aria-label="Repo">
                            {tabList.map((item) => (
                                <button
                                    key={item.key}
                                    type="button"
                                    role="tab"
                                    id={`${tabs}-${item.key}`}
                                    className="tab"
                                    aria-selected={tab === item.key}
                                    aria-controls={`${tabs}-panel`}
                                    onClick={() => setTab(item.key)}
                                >
                                    {item.label} <span className="tab__count">{item.count}</span>
                                </button>
                            ))}
                        </div>
                    </header>
                )
            }
        >
            {repo !== null && (
                <div className="viewer__body viewer__body--list" role="tabpanel" id={`${tabs}-panel`} aria-labelledby={`${tabs}-${tab}`}>
                    {tab === 'docs' && <Docs repo={repo} onOpen={open} />}

                    {tab === 'issues' && (
                        <>
                            {openIssues === 0 && <p className="work-empty">No open issues.</p>}
                            {repo.issue_groups.map((group) => (
                                <section key={group.milestone?.id ?? 'none'} className="work-group" aria-label={group.milestone?.title ?? 'No milestone'}>
                                    <h3 className="work-group__title">
                                        {group.milestone !== null && <MilestoneIcon size={14} />}
                                        <span>
                                            {milestoneLabel(group.milestone, timeZone)} · {group.issues.length} open
                                        </span>
                                    </h3>
                                    {group.issues.map((issue) => (
                                        <IssueCard key={issue.id} issue={issue} onOpen={open} />
                                    ))}
                                </section>
                            ))}
                            {showing.issues && closed !== null && (
                                <section className="work-group" aria-label="Closed issues">
                                    <h3 className="work-group__title">Closed</h3>
                                    {closed.issues.length === 0 && <p className="work-empty">No closed issues.</p>}
                                    {closed.issues.map((issue) => (
                                        <IssueCard key={issue.id} issue={issue} onOpen={open} />
                                    ))}
                                </section>
                            )}
                            {closedControls('issues', 'issues')}
                        </>
                    )}

                    {tab === 'pulls' && (
                        <>
                            {repo.pull_requests.length === 0 && <p className="work-empty">No open pull requests.</p>}
                            {repo.pull_requests.length > 0 && (
                                <section className="work-group" aria-label="Open pull requests">
                                    {repo.pull_requests.map((pull) => (
                                        <PullCard key={pull.id} pull={pull} onOpen={open} />
                                    ))}
                                </section>
                            )}
                            {showing.pulls && closed !== null && (
                                <section className="work-group" aria-label="Closed pull requests">
                                    <h3 className="work-group__title">Closed</h3>
                                    {closed.pull_requests.length === 0 && <p className="work-empty">No closed pull requests.</p>}
                                    {closed.pull_requests.map((pull) => (
                                        <PullCard key={pull.id} pull={pull} onOpen={open} />
                                    ))}
                                </section>
                            )}
                            {closedControls('pulls', 'pull requests')}
                        </>
                    )}
                </div>
            )}
        </ViewerPanel>
    );
}

/** The repo's READMEs and docs, by path. One that isn't stored still opens: the doc view says why and points at GitHub. */
function Docs({ repo, onOpen }: { repo: RepositoryDetail; onOpen: (target: ViewTarget) => void }) {
    if (repo.documents.length === 0) {
        return <p className="work-empty">No docs in this repo.</p>;
    }

    return (
        <ul className="doc-list">
            {repo.documents.map((doc) => (
                <li key={doc.id}>
                    <button
                        type="button"
                        className="doc-row"
                        data-skipped={doc.skipped}
                        // Named in full, so a screen reader doesn't run the path and the note together.
                        aria-label={doc.skipped ? `${doc.path}, not stored` : undefined}
                        onClick={() => onOpen({ kind: 'document', id: doc.id })}
                    >
                        <FileIcon size={18} />
                        <span className="doc-row__path">{doc.path}</span>
                        {doc.skipped && <span className="doc-row__note">not stored</span>}
                    </button>
                </li>
            ))}
        </ul>
    );
}

/**
 * An issue in the list. Its short name is what a screen reader calls it; its
 * labels, its pull request and that pull request's CI (or "No PR") are read
 * after, as its description.
 */
function IssueCard({ issue, onOpen }: { issue: IssueListItem; onOpen: (target: ViewTarget) => void }) {
    const marks = useId();

    return (
        <button type="button" className="work-card" aria-label={`Open issue ${issue.number}: ${issue.title}`} aria-describedby={marks} onClick={() => onOpen({ kind: 'issue', id: issue.id })}>
            <span className="work-card__head">
                <span className="work-card__number">#{issue.number}</span>
                <span className="work-card__title">{issue.title}</span>
            </span>
            <span className="work-card__marks" id={marks}>
                {issue.state === 'closed' && <span className="pill pill--filled">Closed</span>}
                {issue.labels.map((label) => (
                    <span key={label} className="pill">
                        {label}
                    </span>
                ))}
                {issue.pull_requests.map((pull) => (
                    <CiChip key={pull.id} ci={pull.ci} label={`PR #${pull.number}`} />
                ))}
                {issue.pull_requests.length === 0 && issue.state === 'open' && <span className="work-card__none">No PR</span>}
            </span>
        </button>
    );
}

function PullCard({ pull, onOpen }: { pull: PullRequestListItem; onOpen: (target: ViewTarget) => void }) {
    const marks = useId();

    return (
        <button
            type="button"
            className="work-card"
            aria-label={`Open pull request ${pull.number}: ${pull.title}`}
            aria-describedby={marks}
            onClick={() => onOpen({ kind: 'pull_request', id: pull.id })}
        >
            <span className="work-card__head">
                <span className="work-card__number">#{pull.number}</span>
                <span className="work-card__title">{pull.title}</span>
            </span>
            <span className="work-card__marks" id={marks}>
                {(pull.state !== 'open' || pull.draft) && <span className="pill pill--filled">{pullRequestStateWord(pull.state, pull.draft)}</span>}
                {pull.state === 'open' && <CiChip ci={pull.ci} />}
            </span>
        </button>
    );
}
