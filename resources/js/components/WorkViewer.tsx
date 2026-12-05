import { useId } from 'react';
import { api } from '../api/client';
import type { CheckItem, IssueDetail, PullRequestDetail, PullRequestRef, WorkComment } from '../api/types';
import { dateLabel } from '../lib/dates';
import { checkLine, ciWord, countLabel, milestoneLabel, pullRequestStateWord } from '../lib/repos';
import type { ViewTarget } from '../lib/viewing';
import { CiChip, CiMark } from './Ci';
import { AlertIcon, CheckIcon, CrossIcon, IssueIcon, PullRequestIcon, RunningIcon, SkipIcon } from './icons';
import { Markdown } from './Markdown';
import { GitHubLink, Leave, useRemote, ViewerPanel, type ViewProps } from './ViewerFrame';

type Work = IssueDetail | PullRequestDetail;

interface Props extends ViewProps {
    kind: 'issue' | 'pull_request';
    /** Open the pull request that closes this issue, or the issue this pull request closes, over it. */
    onOpen: (target: ViewTarget, from: string) => void;
}

/**
 * An issue or a pull request as it is on GitHub: title, state, labels, what
 * it is linked to and how that stands, the body, and the comments in order.
 * Read-only, and nothing here calls a model.
 */
export function WorkViewer({ kind, id, active, back, timeZone, onBack, onClose, onOpen }: Props) {
    const remote = useRemote<Work>(() => (kind === 'issue' ? api.issue(id) : api.pullRequest(id)));
    const work = remote.data;
    const name = work === null ? null : `${work.repository.name} #${work.number}`;
    const open = (target: ViewTarget) => onOpen(target, name ?? '');

    return (
        <ViewerPanel
            label={work === null ? (kind === 'issue' ? 'Issue' : 'Pull request') : `${name}: ${work.title}`}
            active={active}
            back={back}
            onBack={onBack}
            onClose={onClose}
            remote={remote}
            loaded={work !== null}
            header={
                work !== null && (
                    <header className="viewer__header">
                        <div className="viewer__bar">
                            <Leave back={back} onBack={onBack} onClose={onClose} />
                            <p className="viewer__crumb">
                                {work.repository.name} <span className="viewer__crumb-number">#{work.number}</span>
                            </p>
                            <GitHubLink url={work.url} />
                        </div>
                        <h1 className="viewer__headline">{work.title}</h1>
                        <div className="work-meta">
                            {work.type === 'issue' ? (
                                <>
                                    <span className="pill pill--filled">
                                        {work.state === 'open' ? <IssueIcon size={12} /> : <CheckIcon size={12} />}
                                        {work.state === 'open' ? 'Open' : 'Closed'}
                                    </span>
                                    {work.labels.map((label) => (
                                        <span key={label} className="pill">
                                            {label}
                                        </span>
                                    ))}
                                </>
                            ) : (
                                <>
                                    <span className="pill pill--filled">
                                        <PullRequestIcon size={12} />
                                        {pullRequestStateWord(work.state, work.draft)}
                                    </span>
                                    <span className="work-meta__branches">
                                        {work.head_branch} → {work.base_branch}
                                    </span>
                                    {work.issues.map((issue) => (
                                        <button key={issue.id} type="button" className="link-button work-meta__link" onClick={() => open({ kind: 'issue', id: issue.id })}>
                                            Closes #{issue.number}
                                        </button>
                                    ))}
                                </>
                            )}
                            {work.milestone !== null && <span className="work-meta__quiet">{milestoneLabel(work.milestone, timeZone)}</span>}
                            {work.author !== null && <span className="work-meta__quiet">by {work.author}</span>}
                        </div>
                    </header>
                )
            }
        >
            {work !== null && (
                <div className="viewer__body viewer__body--work">
                    {work.type === 'issue' && work.pull_requests.map((pull) => <LinkedPull key={pull.id} pull={pull} onOpen={open} />)}

                    {work.type === 'pull_request' && <Ci pull={work} />}

                    {work.body.trim() === '' ? (
                        <p className="work-empty">No description.</p>
                    ) : (
                        <article className="viewer__article viewer__article--work">
                            <Markdown text={work.body} gfm base={work.url} />
                        </article>
                    )}

                    <section className="comments" aria-label="Comments">
                        <h2 className="comments__title">
                            {work.type === 'pull_request' && work.comments.length > 0 ? 'Review · ' : ''}
                            {countLabel(work.comments.length, 'comment')}
                        </h2>
                        {work.comments.map((comment) => (
                            <Comment key={`${comment.kind}:${comment.id}`} comment={comment} base={comment.url ?? work.url} timeZone={timeZone} />
                        ))}
                    </section>
                </div>
            )}
        </ViewerPanel>
    );
}

/**
 * The pull request that closes an issue, as a card that opens it. Its short
 * name is what a screen reader calls it; its title, state and CI are read
 * after, as its description.
 */
function LinkedPull({ pull, onOpen }: { pull: PullRequestRef; onOpen: (target: ViewTarget) => void }) {
    const about = useId();

    return (
        <button type="button" className="work-link" aria-label={`Open pull request ${pull.number}`} aria-describedby={about} onClick={() => onOpen({ kind: 'pull_request', id: pull.id })}>
            <PullRequestIcon size={20} />
            <span className="work-link__described" id={about}>
                <span className="work-link__text">
                    <span className="work-link__title">
                        #{pull.number} {pull.title}
                    </span>
                    <span className="work-link__line">{pullRequestStateWord(pull.state, pull.draft)} · closes this issue</span>
                </span>
                {pull.state === 'open' && <CiChip ci={pull.ci} />}
            </span>
        </button>
    );
}

/**
 * A pull request's CI on its latest push, then each check. The server works
 * out what it adds up to; this only says it, in words beside every mark.
 */
function Ci({ pull }: { pull: PullRequestDetail }) {
    if (pull.ci === 'none' && pull.checks.length === 0) {
        return (
            <section className="ci" aria-label="CI">
                <p className="ci__none">No CI on this pull request</p>
            </section>
        );
    }

    return (
        <section className="ci" aria-label="CI" data-ci={pull.ci}>
            <div className="ci__head">
                <span className="ci__mark">{pull.ci === 'failing' ? <AlertIcon size={18} /> : <CiMark ci={pull.ci} size={18} />}</span>
                <h2 className="ci__title">{pull.ci === 'none' ? 'No CI result' : `CI ${ciWord(pull.ci).toLowerCase()}`}</h2>
                <span className="ci__sha">on {pull.head_sha.slice(0, 7)}, the latest push</span>
            </div>
            {pull.checks.length > 0 && (
                <ul className="ci__checks">
                    {pull.checks.map((check, index) => (
                        <li key={`${check.name}:${index}`}>
                            <Check check={check} />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

const CHECK_ICONS = { passed: CheckIcon, failed: CrossIcon, running: RunningIcon, skipped: SkipIcon } as const;

function Check({ check }: { check: CheckItem }) {
    const Mark = CHECK_ICONS[check.state];

    const content = (
        <>
            <span className="check__mark">
                <Mark size={14} />
            </span>
            <span className="check__name">{check.name}</span>
            <span className="check__line">{checkLine(check)}</span>
        </>
    );

    return check.url === null ? (
        <div className="check" data-state={check.state}>
            {content}
        </div>
    ) : (
        <a className="check" data-state={check.state} href={check.url} target="_blank" rel="noopener noreferrer">
            {content}
        </a>
    );
}

/**
 * Someone's comment, on Raised. One of Orc's own, or a build run's, is
 * quieter, on Inset, and signed "Orc" or "Donna's run": it is the tool
 * reporting, not a person talking.
 */
function Comment({ comment, base, timeZone }: { comment: WorkComment; base: string | null; timeZone: string }) {
    return (
        <article className="comment" data-orc={comment.orc || comment.run}>
            <p className="comment__meta">
                <span className="comment__author">{comment.orc ? 'Orc' : comment.run ? "Donna's run" : comment.author}</span>
                {comment.posted_at !== null && <span> · {dateLabel(comment.posted_at, timeZone)}</span>}
                {comment.path !== null && (
                    <span>
                        {' '}
                        · on{' '}
                        <code className="comment__path">
                            {comment.path}
                            {comment.line !== null ? `:${comment.line}` : ''}
                        </code>
                    </span>
                )}
            </p>
            {comment.body.trim() !== '' && <Markdown text={comment.body} gfm base={base} />}
        </article>
    );
}
