import { useId } from 'react';
import type { LookupMatch, ProjectStatus, ProjectSummary, RepositorySummary } from '../api/types';
import { ciWord, groupRepos, projectLine, projectTagline, repoLine } from '../lib/repos';
import type { ViewTarget } from '../lib/viewing';
import { CiChip } from './Ci';
import { ChevronIcon, FileIcon, IssueIcon, PullRequestIcon, RepoIcon } from './icons';

/*
 | The answers to /projects, /repos and a lookup that found several things,
 | drawn as cards inside one of Donna's bubbles. They are what the server
 | sent when he asked: nothing here calls a model.
 */

const STATUS_GROUPS: { status: ProjectStatus; title: string }[] = [
    { status: 'active', title: 'Active' },
    { status: 'parked', title: 'Parked' },
    { status: 'proposed', title: 'Proposed' },
];

/**
 * /projects: a card per project, grouped Active, Parked, Proposed. A project
 * with repos says how its issues and pull requests stand; tapping it opens
 * its repos. One with no repo is only its name.
 */
export function ProjectListing({
    projects,
    unlinked,
    onProject,
    onCommand,
}: {
    projects: ProjectSummary[];
    /** How many repos are in no project. */
    unlinked: number;
    onProject: (project: ProjectSummary) => void;
    onCommand: (text: string) => void;
}) {
    const groups = STATUS_GROUPS.map((group) => ({ ...group, projects: projects.filter((project) => project.status === group.status) })).filter(
        (group) => group.projects.length > 0,
    );

    return (
        <div className="file-listing">
            {groups.map((group) => (
                <section key={group.status} className="file-listing__group" aria-label={group.title}>
                    <h3 className="file-listing__title">{group.title}</h3>
                    {group.projects.map((project) => (
                        <ProjectCard key={project.id} project={project} onProject={onProject} />
                    ))}
                </section>
            ))}
            {unlinked > 0 && (
                <p className="listing-note">
                    <span>
                        {unlinked} {unlinked === 1 ? "repo isn't" : "repos aren't"} in a project.
                    </span>
                    <button type="button" className="link-button listing-note__command" onClick={() => onCommand('/repos')}>
                        /repos
                    </button>
                </p>
            )}
        </div>
    );
}

function ProjectCard({ project, onProject }: { project: ProjectSummary; onProject: (project: ProjectSummary) => void }) {
    const tagline = projectTagline(project);
    const line = projectLine(project);

    // What a screen reader reads after the card's short name: its repos, its counts and each pull request's CI.
    const about = useId();

    const content = (
        <span className="project-card__described" id={about}>
            <span className="project-card__head">
                <span className="project-card__name">{project.name}</span>
                {tagline !== '' && <span className="project-card__tagline">{tagline}</span>}
            </span>
            {line !== null && <span className="project-card__line">{line}</span>}
            {project.pull_requests.length > 0 && (
                <span className="project-card__chips">
                    {project.pull_requests.map((pull) => (
                        <CiChip key={pull.id} ci={pull.ci} label={`#${pull.number} ${ciWord(pull.ci)}`} />
                    ))}
                </span>
            )}
        </span>
    );

    // A project with no repo has nothing to open.
    if (project.repositories.length === 0) {
        return <div className="project-card">{content}</div>;
    }

    return (
        <button type="button" className="project-card" aria-label={`Open project ${project.name}`} aria-describedby={about} onClick={() => onProject(project)}>
            {content}
        </button>
    );
}

/** /repos: a card per repo under its project, the ones in no project last. Tapping one opens it. */
export function RepoListing({ repos, timeZone, onOpen }: { repos: RepositorySummary[]; timeZone: string; onOpen: (target: ViewTarget) => void }) {
    return (
        <div className="file-listing">
            {groupRepos(repos).map((group) => (
                <section key={group.title} className="file-listing__group" aria-label={group.title}>
                    <h3 className="file-listing__title">{group.title}</h3>
                    {group.repos.map((repo) => (
                        <button key={repo.id} type="button" className="repo-card" aria-label={`Open repo ${repo.name}`} onClick={() => onOpen({ kind: 'repo', id: repo.id })}>
                            <span className="repo-card__icon">
                                <RepoIcon size={20} />
                            </span>
                            <span className="repo-card__text">
                                <span className="repo-card__name">{repo.name}</span>
                                <span className="repo-card__line">{repoLine(repo, timeZone)}</span>
                            </span>
                            <span className="repo-card__chevron">
                                <ChevronIcon direction="right" size={16} />
                            </span>
                        </button>
                    ))}
                </section>
            ))}
        </div>
    );
}

const MATCH_KINDS = { issue: 'issue', pull_request: 'pull request', document: 'doc' } as const;

/** What `/issue` or `/doc` found when it found more than one thing: a card each, to choose from. */
export function MatchListing({ matches, onOpen }: { matches: LookupMatch[]; onOpen: (target: ViewTarget) => void }) {
    return (
        <div className="file-listing__group">
            {matches.map((match) => (
                <button
                    key={`${match.type}:${match.id}`}
                    type="button"
                    className="repo-card"
                    aria-label={`Open ${MATCH_KINDS[match.type]} ${match.title} in ${match.repository}`}
                    onClick={() => onOpen({ kind: match.type, id: match.id })}
                >
                    <span className="repo-card__icon">
                        {match.type === 'document' ? <FileIcon size={20} /> : match.type === 'issue' ? <IssueIcon size={20} /> : <PullRequestIcon size={20} />}
                    </span>
                    <span className="repo-card__text">
                        <span className="repo-card__name" data-mono={match.type === 'document'}>
                            {match.title}
                        </span>
                        <span className="repo-card__line">{match.repository}</span>
                    </span>
                </button>
            ))}
        </div>
    );
}
