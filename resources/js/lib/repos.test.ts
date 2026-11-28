import { describe, expect, it } from 'vitest';
import type { ProjectSummary, PullRequestRef, RepositorySummary } from '../api/types';
import { agoLabel, checkLine, dueLabel, groupRepos, projectLine, projectTagline, repoLine } from './repos';

const zone = 'America/Chicago';

// 2:00 PM on Saturday Nov 28 in Chicago.
const now = new Date('2026-11-28T20:00:00Z');

describe('agoLabel', () => {
    it.each([
        ['2026-11-28T19:59:40Z', 'just now'],
        ['2026-11-28T19:40:00Z', '20m ago'],
        ['2026-11-28T18:00:00Z', '2h ago'],
        // 12:30 AM the same day in Chicago.
        ['2026-11-28T06:30:00Z', '13h ago'],
        // 11:30 PM the evening before, in Chicago: a different day there, though the same one in UTC.
        ['2026-11-28T05:30:00Z', 'yesterday'],
        ['2026-11-21T16:00:00Z', 'Nov 21'],
        ['2025-08-03T16:00:00Z', 'Aug 3, 2025'],
    ])('says %s as %j', (moment, label) => {
        expect(agoLabel(moment, zone, now)).toBe(label);
    });
});

describe('dueLabel', () => {
    it('gives the date as written, and the year only when it is not this one', () => {
        expect(dueLabel('2026-12-05', zone, now)).toBe('due Dec 5');
        expect(dueLabel('2027-01-25', zone, now)).toBe('due Jan 25, 2027');
    });
});

function project(overrides: Partial<ProjectSummary> = {}): ProjectSummary {
    return { id: 1, name: 'Fibermade', tier: 'main', status: 'active', owner: null, repositories: [{ id: 1, name: 'fibermade-app' }], open_issues: 0, open_issues_with_pr: 0, pull_requests: [], ...overrides };
}

const pull: PullRequestRef = { id: 48, number: 48, title: 'Shopify product import', state: 'open', draft: false, ci: 'passing', repository: { id: 1, name: 'fibermade-app' } };

describe('a project line', () => {
    it.each([
        [{ open_issues: 7, open_issues_with_pr: 3, pull_requests: [pull] }, '7 open issues, 3 with a PR'],
        [{ open_issues: 1, open_issues_with_pr: 1, pull_requests: [pull] }, '1 open issue, 1 with a PR'],
        [{ open_issues: 1 }, '1 open issue · no open PRs'],
        [{ open_issues: 0, pull_requests: [pull] }, 'No open issues'],
        [{}, 'No open issues · no open PRs'],
    ])('counts %j as %j', (counts, line) => {
        expect(projectLine(project(counts))).toBe(line);
    });

    it('is left out for a project with no repo: there is nothing to count', () => {
        expect(projectLine(project({ repositories: [] }))).toBeNull();
    });

    it('names the tier, the repos and whose it is beside the project', () => {
        expect(projectTagline(project({ repositories: [{ id: 1, name: 'fibermade-app' }, { id: 2, name: 'fibermade-website' }] }))).toBe('Main · fibermade-app, fibermade-website');
        expect(projectTagline(project({ tier: 'secondary', owner: 'Kristen', repositories: [] }))).toBe("Secondary · Kristen's");
        expect(projectTagline(project({ tier: null, repositories: [] }))).toBe('');
    });
});

function repo(id: number, name: string, project: RepositorySummary['project'], overrides: Partial<RepositorySummary> = {}): RepositorySummary {
    return { id, name, owner: 'joshevensen', private: true, description: null, url: `https://github.com/joshevensen/${name}`, pushed_at: '2026-11-28T18:00:00Z', project, ...overrides };
}

describe('repos by project', () => {
    const fibermade = { id: 10, name: 'Fibermade', status: 'active' as const };

    // A repo is only in a project once Josh has agreed to it.
    it('groups repos under their project, and puts the ones in none, proposed for one or left in a dropped one last', () => {
        const groups = groupRepos([
            repo(1, 'fibermade-app', fibermade),
            repo(3, 'donna', { id: 11, name: 'Donna', status: 'parked' }),
            repo(2, 'fibermade-website', fibermade),
            repo(4, 'pattern-parser', { id: 12, name: 'Pattern Parser', status: 'proposed' }),
            repo(5, 'dotfiles', null),
            repo(6, 'old-shop', { id: 13, name: 'Old shop', status: 'dropped' }),
        ]);

        expect(groups.map((group) => [group.title, group.repos.map((listed) => listed.name)])).toEqual([
            ['Fibermade', ['fibermade-app', 'fibermade-website']],
            ['Donna', ['donna']],
            ['Not in a project', ['pattern-parser', 'dotfiles', 'old-shop']],
        ]);
    });

    it('says whether a repo is private and when it was pushed, and which project Donna proposed for it', () => {
        expect(repoLine(repo(1, 'fibermade-app', fibermade), zone, now)).toBe('Private · pushed 2h ago');
        expect(repoLine(repo(4, 'pattern-parser', { id: 12, name: 'Pattern Parser', status: 'proposed' }, { private: false, pushed_at: null }), zone, now)).toBe(
            'Proposed: Pattern Parser · Public · never pushed',
        );
    });
});

describe('a check', () => {
    it.each([
        [{ state: 'failed', seconds: 120 }, 'Failed · 2m'],
        [{ state: 'passed', seconds: 18 }, 'Passed · 18s'],
        [{ state: 'passed', seconds: 3900 }, 'Passed · 1h 5m'],
        [{ state: 'passed', seconds: 0 }, 'Passed'],
        [{ state: 'passed', seconds: null }, 'Passed'],
        [{ state: 'running', seconds: 40 }, 'Running'],
        [{ state: 'skipped', seconds: null }, 'Skipped'],
    ] as const)('reads %j as %j', (check, line) => {
        expect(checkLine(check)).toBe(line);
    });
});
