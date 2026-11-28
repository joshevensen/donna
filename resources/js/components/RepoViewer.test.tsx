import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { api } from '../api/client';
import type { IssueListItem, RepositoryDetail } from '../api/types';
import { RepoViewer } from './RepoViewer';

vi.mock('../api/client', async (original) => ({
    ...(await original<typeof import('../api/client')>()),
    api: { repository: vi.fn() },
}));

function listed(number: number, title: string, overrides: Partial<IssueListItem> = {}): IssueListItem {
    return { id: number, number, title, state: 'open', labels: [], milestone: null, pull_requests: [], ...overrides };
}

function repo(overrides: Partial<RepositoryDetail> = {}): RepositoryDetail {
    return {
        id: 1,
        name: 'fibermade-app',
        owner: 'joshevensen',
        private: true,
        description: null,
        url: 'https://github.com/joshevensen/fibermade-app',
        pushed_at: null,
        project: { id: 10, name: 'Fibermade', status: 'active' },
        default_branch: 'main',
        documents: [
            { id: 1, path: 'README.md', skipped: false },
            { id: 2, path: 'docs/export.md', skipped: true },
        ],
        issue_groups: [
            { milestone: { id: 1, title: 'Launch', due_on: null }, issues: [listed(42, 'Migrate a Shopify store', { labels: ['migration'], pull_requests: [{ id: 48, number: 48, state: 'open', ci: 'failing' }] })] },
            { milestone: null, issues: [listed(39, 'Yarn weight filter is case-sensitive')] },
        ],
        pull_requests: [{ id: 48, number: 48, title: 'Shopify product import', state: 'open', draft: true, ci: 'failing' }],
        ...overrides,
    };
}

function open() {
    const onOpen = vi.fn();

    render(<RepoViewer id={1} active back={null} timeZone="America/Chicago" onBack={vi.fn()} onClose={vi.fn()} onOpen={onOpen} />);

    return { onOpen };
}

describe('a repo', () => {
    it('opens on its issues, grouped by milestone as the server ordered them, each with its labels and its pull request', async () => {
        const user = userEvent.setup();
        vi.mocked(api.repository).mockResolvedValue(repo());

        const { onOpen } = open();

        expect((await screen.findByRole('tab', { name: 'Issues 2' })).getAttribute('aria-selected')).toBe('true');
        expect(screen.getByText('Fibermade · Private · never pushed')).toBeTruthy();

        const launch = screen.getByRole('region', { name: 'Launch' });

        expect(within(launch).getByText('Launch · 1 open')).toBeTruthy();
        expect(within(launch).getByText('migration')).toBeTruthy();
        expect(within(launch).getByText('PR #48').closest('.ci-chip')?.getAttribute('data-ci')).toBe('failing');
        expect(within(screen.getByRole('region', { name: 'No milestone' })).getByText('No PR')).toBeTruthy();

        // A screen reader is told the card's labels, its pull request and that pull request's CI in words, not only its name.
        const card = within(launch).getByRole('button', { name: /Open issue 42/ });
        const described = document.getElementById(card.getAttribute('aria-describedby') ?? '')?.textContent;

        expect(described).toContain('migration');
        expect(described).toContain('PR #48, CI: Failing');

        await user.click(card);

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({ kind: 'issue', id: 42 }, 'fibermade-app');
    });

    it('fetches closed issues only when asked, then a page more while there is one', async () => {
        const user = userEvent.setup();
        const closed = (number: number) => listed(number, `Closed issue ${number}`, { state: 'closed' });

        vi.mocked(api.repository).mockImplementation(async (_id, page) =>
            page === undefined ? repo() : repo({ closed: { issues: [closed(30 - page)], pull_requests: [], next_page: page === 1 ? 2 : null } }),
        );

        open();

        await user.click(await screen.findByRole('button', { name: 'Show closed issues' }));

        expect(await screen.findByText('Closed issue 29')).toBeTruthy();
        expect(api.repository).toHaveBeenLastCalledWith(1, 1);

        await user.click(screen.getByRole('button', { name: 'Show more' }));

        expect(await screen.findByText('Closed issue 28')).toBeTruthy();
        expect(screen.getByText('Closed issue 29')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Show more' })).toBeNull();
    });

    it('lists its docs by path and opens one, including one that is not stored, which says so', async () => {
        const user = userEvent.setup();
        vi.mocked(api.repository).mockResolvedValue(repo());

        const { onOpen } = open();

        await user.click(await screen.findByRole('tab', { name: 'Docs 2' }));

        await user.click(screen.getByRole('button', { name: 'README.md' }));

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({ kind: 'document', id: 1 }, 'fibermade-app');

        // The doc view is where it says why, and points at GitHub.
        await user.click(screen.getByRole('button', { name: 'docs/export.md, not stored' }));

        expect(onOpen).toHaveBeenLastCalledWith({ kind: 'document', id: 2 }, 'fibermade-app');
    });

    it('lists open pull requests with a draft marked and CI in words', async () => {
        const user = userEvent.setup();
        vi.mocked(api.repository).mockResolvedValue(repo());

        open();

        await user.click(await screen.findByRole('tab', { name: 'Pull requests 1' }));

        const pull = screen.getByRole('button', { name: /Open pull request 48/ });

        expect(within(pull).getByText('Draft')).toBeTruthy();
        expect(within(pull).getByText('Failing')).toBeTruthy();
    });
});
