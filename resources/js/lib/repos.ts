import type { CheckItem, CiResult, MilestoneRef, ProjectSummary, PullRequestState, RepositorySummary } from '../api/types';
import { dayKey } from './dates';

/*
 | How Josh's code projects are worded wherever they show: the project lines,
 | the repo cards, the viewer. All of it is formatting of what the server
 | counted and worked out; nothing here decides what CI means.
 */

function plural(count: number, one: string): string {
    return `${count} ${one}${count === 1 ? '' : 's'}`;
}

function daysBetween(earlierKey: string, laterKey: string): number {
    return Math.round((Date.parse(`${laterKey}T00:00:00Z`) - Date.parse(`${earlierKey}T00:00:00Z`)) / 86_400_000);
}

/** "Nov 21", with the year only when it isn't this one. */
function shortDate(date: Date, timeZone: string, now: Date): string {
    const sameYear = dayKey(date, timeZone).slice(0, 4) === dayKey(now, timeZone).slice(0, 4);

    return new Intl.DateTimeFormat('en-US', { timeZone, month: 'short', day: 'numeric', ...(sameYear ? {} : { year: 'numeric' }) }).format(date);
}

/**
 * How long ago something happened, as short as it can be said: "just now",
 * "20m ago", "2h ago" on the same day, then "yesterday", then the date.
 * Days are Josh's days, in his timezone.
 */
export function agoLabel(moment: string | Date, timeZone: string, now: Date = new Date()): string {
    const date = new Date(moment);
    const minutes = Math.floor((now.getTime() - date.getTime()) / 60_000);
    const days = daysBetween(dayKey(date, timeZone), dayKey(now, timeZone));

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    if (days <= 0) {
        return `${Math.floor(minutes / 60)}h ago`;
    }

    return days === 1 ? 'yesterday' : shortDate(date, timeZone, now);
}

/** A repo's last push: "pushed 2h ago", "pushed Nov 21", or "never pushed". */
export function pushedLabel(pushedAt: string | null, timeZone: string, now: Date = new Date()): string {
    return pushedAt === null ? 'never pushed' : `pushed ${agoLabel(pushedAt, timeZone, now)}`;
}

/** A repo counts as in a project only once Josh has agreed to the project. */
export function trackedProject(repo: Pick<RepositorySummary, 'project'>): { id: number; name: string } | null {
    return repo.project !== null && (repo.project.status === 'active' || repo.project.status === 'parked') ? repo.project : null;
}

/** The second line of a repo card: "Private · pushed 2h ago", led by the project Donna proposed for it, if she has. */
export function repoLine(repo: RepositorySummary, timeZone: string, now: Date = new Date()): string {
    return [
        repo.project?.status === 'proposed' ? `Proposed: ${repo.project.name}` : null,
        repo.private ? 'Private' : 'Public',
        pushedLabel(repo.pushed_at, timeZone, now),
    ]
        .filter((part) => part !== null)
        .join(' · ');
}

export interface RepoGroup {
    /** The project's name, or "Not in a project". */
    title: string;
    repos: RepositorySummary[];
}

export const NO_PROJECT = 'Not in a project';

/**
 * Repos under the project each belongs to, in the order the server sent
 * them, with the ones in no project last. A repo whose project is only
 * proposed, or was dropped, isn't in one yet.
 */
export function groupRepos(repos: RepositorySummary[]): RepoGroup[] {
    const groups = new Map<number, RepoGroup>();
    const loose: RepositorySummary[] = [];

    for (const repo of repos) {
        const project = trackedProject(repo);

        if (project === null) {
            loose.push(repo);
        } else if (groups.has(project.id)) {
            groups.get(project.id)!.repos.push(repo);
        } else {
            groups.set(project.id, { title: project.name, repos: [repo] });
        }
    }

    return [...groups.values(), ...(loose.length > 0 ? [{ title: NO_PROJECT, repos: loose }] : [])];
}

const TIERS = { main: 'Main', secondary: 'Secondary', fun: 'Fun' } as const;

/** Beside a project's name: its tier, its repos, and whose it is when it isn't Josh's. */
export function projectTagline(project: ProjectSummary): string {
    return [
        project.tier !== null ? TIERS[project.tier] : null,
        project.repositories.length > 0 ? project.repositories.map((repo) => repo.name).join(', ') : null,
        project.owner !== null ? `${project.owner}'s` : null,
    ]
        .filter((part) => part !== null)
        .join(' · ');
}

/** A project's line: "7 open issues, 3 with a PR". Null for a project with no repo, which has nothing to count. */
export function projectLine(project: ProjectSummary): string | null {
    if (project.repositories.length === 0) {
        return null;
    }

    const issues =
        project.open_issues === 0
            ? 'No open issues'
            : plural(project.open_issues, 'open issue') + (project.open_issues_with_pr > 0 ? `, ${project.open_issues_with_pr} with a PR` : '');

    return project.pull_requests.length === 0 ? `${issues} · no open PRs` : issues;
}

const CI_WORDS: Record<CiResult, string> = { passing: 'Passing', failing: 'Failing', running: 'Running', none: 'No CI' };

/** CI in a word. It is always said in words: the mark beside it is never the only signal. */
export function ciWord(ci: CiResult): string {
    return CI_WORDS[ci];
}

/** A pull request's state as its pill says it. A draft is only a draft while it is open. */
export function pullRequestStateWord(state: PullRequestState, draft: boolean): string {
    if (state === 'open') {
        return draft ? 'Draft' : 'Open';
    }

    return state === 'merged' ? 'Merged' : 'Closed';
}

/** "due Jan 25", from a calendar date. The year is given when it isn't this one. */
export function dueLabel(dueOn: string, timeZone: string, now: Date = new Date()): string {
    const [year = '', month = '1', day = '1'] = dueOn.split('-');
    const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day), 12));
    const sameYear = year === dayKey(now, timeZone).slice(0, 4);

    return `due ${new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric', ...(sameYear ? {} : { year: 'numeric' }) }).format(date)}`;
}

/** A milestone as an issue or a group header names it: "Launch · due Jan 25". */
export function milestoneLabel(milestone: MilestoneRef | null, timeZone: string, now: Date = new Date()): string {
    if (milestone === null) {
        return 'No milestone';
    }

    return milestone.due_on === null ? milestone.title : `${milestone.title} · ${dueLabel(milestone.due_on, timeZone, now)}`;
}

/** How long a check ran: "18s", "2m", "1h 5m". */
export function durationLabel(seconds: number): string {
    if (seconds < 60) {
        return `${seconds}s`;
    }

    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)}m`;
    }

    const minutes = Math.floor((seconds % 3600) / 60);

    return `${Math.floor(seconds / 3600)}h${minutes > 0 ? ` ${minutes}m` : ''}`;
}

const CHECK_WORDS: Record<CheckItem['state'], string> = { passed: 'Passed', failed: 'Failed', running: 'Running', skipped: 'Skipped' };

/** Beside a check's name: "Failed · 2m", "Passed · 18s", "Running". */
export function checkLine(check: Pick<CheckItem, 'state' | 'seconds'>): string {
    const ran = check.state !== 'running' && check.state !== 'skipped' && check.seconds !== null && check.seconds > 0;

    return ran ? `${CHECK_WORDS[check.state]} · ${durationLabel(check.seconds!)}` : CHECK_WORDS[check.state];
}

/** "2 comments", "1 comment", "No comments". */
export function countLabel(count: number, one: string): string {
    return count === 0 ? `No ${one}s` : plural(count, one);
}
