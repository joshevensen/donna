import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { api, ApiError } from '../api/client';
import type { IssueDetail, PullRequestDetail, WorkComment } from '../api/types';
import { WorkViewer } from './WorkViewer';

vi.mock('../api/client', async (original) => ({
    ...(await original<typeof import('../api/client')>()),
    api: { issue: vi.fn(), pullRequest: vi.fn() },
}));

const app = { id: 1, name: 'fibermade-app' };

function comment(overrides: Partial<WorkComment> = {}): WorkComment {
    return { id: 1, kind: 'conversation', author: 'joshevensen', body: 'Studio two goes first.', orc: false, run: false, path: null, line: null, url: null, posted_at: '2026-11-26T18:00:00Z', ...overrides };
}

function issue(overrides: Partial<IssueDetail> = {}): IssueDetail {
    return {
        id: 42,
        type: 'issue',
        number: 42,
        title: "Migrate a Shopify store's products and stock",
        body: 'A dyer brings their products with them.',
        state: 'open',
        labels: ['migration'],
        author: 'joshevensen',
        assignees: [],
        milestone: { id: 1, title: 'Launch', due_on: null },
        url: 'https://github.com/joshevensen/fibermade-app/issues/42',
        opened_at: '2026-11-25T18:00:00Z',
        closed_at: null,
        repository: app,
        pull_requests: [{ id: 48, number: 48, title: 'Shopify product import', state: 'open', draft: false, ci: 'passing', repository: app }],
        comments: [],
        ...overrides,
    };
}

function pullRequest(overrides: Partial<PullRequestDetail> = {}): PullRequestDetail {
    return {
        id: 51,
        type: 'pull_request',
        number: 51,
        title: 'Wholesale order form for shops',
        body: 'Shops pick colorways on one page.',
        state: 'open',
        draft: false,
        author: 'joshevensen',
        assignees: [],
        milestone: null,
        head_branch: 'claude/wholesale-form',
        base_branch: 'main',
        head_sha: '3f9c2a1d4e5f60718293a4b5c6d7e8f901234567',
        url: 'https://github.com/joshevensen/fibermade-app/pull/51',
        opened_at: '2026-11-27T18:00:00Z',
        closed_at: null,
        merged_at: null,
        repository: app,
        issues: [{ id: 44, number: 44, title: 'Wholesale order form for shops', state: 'open', repository: app }],
        ci: 'failing',
        checks: [
            { name: 'Tests', state: 'failed', url: 'https://github.com/joshevensen/fibermade-app/actions/runs/2', seconds: 120 },
            { name: 'Pint', state: 'passed', url: null, seconds: 18 },
        ],
        comments: [],
        ...overrides,
    };
}

function open(kind: 'issue' | 'pull_request', back: string | null = null) {
    const onOpen = vi.fn();
    const onBack = vi.fn();
    const onClose = vi.fn();

    render(<WorkViewer kind={kind} id={1} active back={back} timeZone="America/Chicago" onBack={onBack} onClose={onClose} onOpen={onOpen} />);

    return { onOpen, onBack, onClose };
}

describe('an issue', () => {
    it('shows its state, labels, milestone and body, and opens the pull request that closes it over itself', async () => {
        const user = userEvent.setup();
        vi.mocked(api.issue).mockResolvedValue(issue());

        const { onOpen } = open('issue');

        expect(await screen.findByRole('heading', { name: "Migrate a Shopify store's products and stock", level: 1 })).toBeTruthy();
        expect(screen.getByText('Open')).toBeTruthy();
        expect(screen.getByText('migration')).toBeTruthy();
        expect(screen.getByText('Launch')).toBeTruthy();
        expect(screen.getByText('A dyer brings their products with them.')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Open on GitHub' }).getAttribute('href')).toBe('https://github.com/joshevensen/fibermade-app/issues/42');

        const linked = screen.getByRole('button', { name: 'Open pull request 48' });

        expect(within(linked).getByText('Open · closes this issue')).toBeTruthy();
        expect(within(linked).getByText('Passing')).toBeTruthy();

        await user.click(linked);

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({ kind: 'pull_request', id: 48 }, 'fibermade-app #42');
    });

    // Orc's comments, and a build run's, are the tool reporting, not a person: quieter, signed, and the marker never shows.
    it.each([
        { by: 'Orc', flags: { orc: true }, body: '<!-- orc:note -->\nOpened #48. Standard tier.', marker: 'orc:note' },
        { by: "Donna's run", flags: { run: true }, body: '<!-- donna:reply 1 -->\nOpened #48. Standard tier.', marker: 'donna:reply' },
    ])('draws a comment of $by quieter and signed $by, and a person’s under their own name', async ({ by, flags, body, marker }) => {
        vi.mocked(api.issue).mockResolvedValue(issue({ comments: [comment(), comment({ id: 2, ...flags, body })] }));

        open('issue');

        const person = (await screen.findByText('Studio two goes first.')).closest('.comment')!;
        const tool = screen.getByText('Opened #48. Standard tier.').closest('.comment')!;

        expect(screen.getByRole('heading', { name: '2 comments' })).toBeTruthy();
        expect(person.getAttribute('data-orc')).toBe('false');
        expect(person.textContent).toContain('joshevensen');
        expect(tool.getAttribute('data-orc')).toBe('true');
        expect(tool.textContent).toContain(by);
        expect(tool.textContent).not.toContain('joshevensen');
        expect(tool.textContent).not.toContain(marker);
    });

    it('says it is no longer on GitHub when it was deleted there, and offers the way back', async () => {
        const user = userEvent.setup();
        vi.mocked(api.issue).mockRejectedValue(new ApiError(404, 'Not found.'));

        const { onBack } = open('issue', 'fibermade-app');

        expect(await screen.findByText('This is no longer on GitHub.')).toBeTruthy();

        await user.click(screen.getByRole('button', { name: 'Back' }));

        expect(onBack).toHaveBeenCalledOnce();
    });
});

describe('a pull request', () => {
    it('says its CI in words on the latest push, lists each check, and links the issue it closes', async () => {
        const user = userEvent.setup();
        vi.mocked(api.pullRequest).mockResolvedValue(pullRequest({ comments: [comment({ kind: 'review_comment', path: 'OrderForm.tsx', line: 88, body: 'Per colorway, not per order.' })] }));

        const { onOpen } = open('pull_request');

        const ci = await screen.findByRole('region', { name: 'CI' });

        expect(within(ci).getByRole('heading', { name: 'CI failing' })).toBeTruthy();
        expect(within(ci).getByText('on 3f9c2a1, the latest push')).toBeTruthy();
        expect(within(ci).getByRole('link', { name: /Tests/ }).textContent).toContain('Failed · 2m');
        expect(within(ci).getByText('Passed · 18s')).toBeTruthy();
        expect(screen.getByText('claude/wholesale-form → main')).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'Review · 1 comment' })).toBeTruthy();
        expect(screen.getByText('OrderForm.tsx:88')).toBeTruthy();

        await user.click(screen.getByRole('button', { name: 'Closes #44' }));

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({ kind: 'issue', id: 44 }, 'fibermade-app #51');
    });

    it('says so when a pull request has no CI at all', async () => {
        vi.mocked(api.pullRequest).mockResolvedValue(pullRequest({ ci: 'none', checks: [] }));

        open('pull_request');

        expect(await screen.findByText('No CI on this pull request')).toBeTruthy();
    });
});
