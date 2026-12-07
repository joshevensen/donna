import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { FileItem, MessageFile } from '../api/types';
import { buildRows, type TimelineItem } from '../lib/timeline';
import { Thread } from './Thread';

const now = new Date('2026-11-27T21:00:00Z');

function card(overrides: Partial<MessageFile> = {}): MessageFile {
    return { id: 7, name: 'stripe-payouts-nov.csv', kind: 'csv', role: 'attached', kept: false, deleted: false, size_bytes: 49_152, meta: { rows: 1284 }, note: null, ...overrides };
}

function listed(overrides: Partial<FileItem> = {}): FileItem {
    return {
        id: 7,
        name: 'stripe-payouts-nov.csv',
        kind: 'csv',
        mime: 'text/csv',
        size_bytes: 49_152,
        kept: false,
        deleted: false,
        extraction: 'ready',
        extraction_error: null,
        meta: { rows: 1284 },
        version: 1,
        last_author: 'josh',
        editable: false,
        created_at: '2026-11-27T20:03:00Z',
        updated_at: '2026-11-27T20:03:00Z',
        ...overrides,
    };
}

let nextId = 1;

function message(author: 'josh' | 'donna', bubbles: string[], files: MessageFile[]): TimelineItem {
    return {
        kind: 'message',
        message: {
            id: nextId++,
            author,
            body: bubbles.join('\n---\n'),
            bubbles,
            status: 'complete',
            in_reply_to_id: null,
            error: null,
            sources: [],
            actions: [],
            files,
            client_key: null,
            discussion: false,
            eval: false,
            created_at: '2026-11-27T20:05:00Z',
        },
    };
}

function show(items: TimelineItem[]) {
    const onOpenFile = vi.fn();
    const onRetrySend = vi.fn();
    const onDiscardSend = vi.fn();
    const onOpen = vi.fn();
    const onProject = vi.fn();
    const onCommand = vi.fn();

    render(
        <Thread
            rows={buildRows(items, { timeZone: 'America/Chicago', now, typing: false })}
            timeZone="America/Chicago"
            hasOlder={false}
            loadingOlder={false}
            onLoadOlder={vi.fn()}
            onRetrySend={onRetrySend}
            onDiscardSend={onDiscardSend}
            onRetryReply={vi.fn()}
            onDecide={vi.fn()}
            onShowSources={vi.fn()}
            onOpenFile={onOpenFile}
            onOpen={onOpen}
            onProject={onProject}
            onCommand={onCommand}
            runAction={vi.fn()}
        />,
    );

    return { onOpenFile, onRetrySend, onDiscardSend, onOpen, onProject, onCommand };
}

describe('file cards in the thread', () => {
    it("renders Josh's messages as markdown, with raw HTML still dropped", () => {
        show([message('josh', ['- one\n- **two**\n\n<script>alert(1)</script>'], [])]);

        expect(screen.getAllByRole('listitem')).toHaveLength(2);
        expect(screen.getByText('two').tagName).toBe('STRONG');
        expect(document.querySelector('script')).toBeNull();
    });

    it('shows what Josh attached as a card that opens the file, without toggling the bubble’s time', async () => {
        const user = userEvent.setup();
        const { onOpenFile } = show([message('josh', ['Which of these payouts are late?'], [card()])]);

        const open = screen.getByRole('button', { name: 'Open stripe-payouts-nov.csv' });

        expect(within(open).getByText('CSV · 1,284 rows · 48 KB')).toBeTruthy();

        await user.click(open);

        expect(onOpenFile).toHaveBeenCalledExactlyOnceWith(7);
        expect(screen.queryByText('2:05 PM')).toBeNull();
    });

    // A keep Donna made on her own has to be visible without reading her reply.
    it('shows what Donna edited under her reply, with what changed and a Kept badge', () => {
        show([
            message('josh', ['Replace Fibermade Co with Fibermade in the launch plan.'], []),
            message('donna', ['Done, 14 of them.'], [card({ id: 9, name: 'launch-plan.md', kind: 'markdown', role: 'edited', kept: true, note: "Replaced 14 matches of 'Fibermade Co'" })]),
        ]);

        const edited = screen.getByRole('button', { name: 'Open launch-plan.md, kept, edited' });

        expect(within(edited).getByText("Edited · Replaced 14 matches of 'Fibermade Co'")).toBeTruthy();
        expect(within(edited).getByText('Kept')).toBeTruthy();
    });

    it('leaves a deleted file’s card in place, saying so, with nothing to open', () => {
        show([message('josh', ['Old export.'], [card({ deleted: true, kept: true })])]);

        expect(screen.getByText('Deleted')).toBeTruthy();
        expect(screen.queryByRole('button', { name: /Open stripe-payouts-nov.csv/ })).toBeNull();
        expect(screen.queryByText('Kept')).toBeNull();
    });

    it('answers /files with kept files first, then the recent ones, each with when it arrived', async () => {
        const user = userEvent.setup();
        const note = {
            id: 'n1',
            who: 'donna' as const,
            text: '',
            createdAt: '2026-11-27T20:10:00Z',
            files: [
                listed({ id: 1, name: 'launch-plan.md', kind: 'markdown', kept: true, created_at: new Date().toISOString() }),
                listed({ id: 2, name: 'houston-logistics.pdf', kind: 'pdf', kept: true, created_at: '2025-11-24T18:00:00Z' }),
                listed({ id: 3 }),
            ],
        };

        const { onOpenFile } = show([{ kind: 'note', note }]);

        const kept = screen.getByRole('region', { name: 'Kept' });
        const recent = screen.getByRole('region', { name: 'Recent, not kept' });

        expect(within(kept).getAllByRole('button').map((button) => button.getAttribute('aria-label'))).toEqual(['Open launch-plan.md, kept', 'Open houston-logistics.pdf, kept']);
        expect(within(kept).getByText(/^Today, \d+:\d\d [AP]M$/)).toBeTruthy();
        expect(within(kept).getByText('Nov 24, 2025')).toBeTruthy();
        expect(within(recent).getByRole('button', { name: 'Open stripe-payouts-nov.csv' })).toBeTruthy();

        await user.click(within(kept).getByRole('button', { name: 'Open houston-logistics.pdf, kept' }));

        expect(onOpenFile).toHaveBeenCalledExactlyOnceWith(2);
    });
});

describe('command answers drawn as cards', () => {
    it('answers /tasks with a heading per repo and status, a PR link only where there is a pull request, and /drafts with no PR links', () => {
        const row = (id: number, title: string, status: 'review' | 'ready' | 'idea', pull_request: { number: number; url: string } | null) => ({
            id,
            label: `Task ${id}`,
            title,
            status,
            repository: { id: 1, name: 'donna' },
            pull_request,
        });
        const tasks = [row(6, 'Tasks command', 'review', { number: 25, url: 'https://github.com/joshevensen/donna/pull/25' }), row(7, 'Queue view', 'ready', null), row(8, 'An idea', 'idea', null)];
        const note = (kind: 'active' | 'drafts') => ({ kind: 'note' as const, note: { id: kind, who: 'donna' as const, text: '', cards: { kind: 'tasks' as const, list: kind, tasks }, createdAt: '2026-11-27T20:10:00Z' } });

        show([note('active')]);

        expect(screen.getByRole('heading', { name: 'donna' })).toBeTruthy();
        expect(screen.getAllByRole('heading', { level: 4 }).map((heading) => heading.textContent)).toEqual(['Review', 'Ready']);
        const link = screen.getByRole('link', { name: 'PR #25' });
        expect(link.getAttribute('href')).toBe('https://github.com/joshevensen/donna/pull/25');
        expect(screen.getAllByRole('link')).toHaveLength(1);
        expect(screen.getByText('Task 7').closest('li')?.textContent).toBe('Task 7Queue view');
        expect(screen.queryByText('An idea')).toBeNull();
    });

    it('answers /drafts with the drafts and ideas and no PR links, even for a task that has a pull request', () => {
        const draft = { id: 8, label: 'Task 8', title: 'An idea', status: 'idea' as const, repository: { id: 1, name: 'donna' }, pull_request: { number: 3, url: 'https://github.com/x/y/pull/3' } };

        show([{ kind: 'note', note: { id: 'd', who: 'donna', text: '', cards: { kind: 'tasks', list: 'drafts', tasks: [draft] }, createdAt: '2026-11-27T20:10:00Z' } }]);

        expect(screen.getByText('An idea')).toBeTruthy();
        expect(screen.queryAllByRole('link')).toHaveLength(0);
        expect(screen.queryAllByRole('heading', { level: 4 })).toHaveLength(0);
    });

    const pull = (number: number, ci: 'passing' | 'failing' | 'running' | 'none') => ({ id: number, number, title: 'A pull request', state: 'open' as const, draft: false, ci, repository: { id: 1, name: 'fibermade-app' } });

    const fibermade = {
        id: 10,
        name: 'Fibermade',
        tier: 'main' as const,
        status: 'active' as const,
        owner: null,
        repositories: [{ id: 1, name: 'fibermade-app' }],
        open_issues: 7,
        open_issues_with_pr: 3,
        pull_requests: [pull(48, 'passing'), pull(51, 'failing'), pull(12, 'none')],
    };

    // CI is never a color alone: a failing pull request says so.
    it('answers /projects with a line per project and each pull request’s CI in words, and tapping a project asks for its repos', async () => {
        const user = userEvent.setup();
        const kitchen = { ...fibermade, id: 2, name: 'Kitchen remodel', tier: 'secondary' as const, owner: 'Kristen', repositories: [], open_issues: 0, open_issues_with_pr: 0, pull_requests: [] };
        const cards = { kind: 'projects' as const, projects: [fibermade, kitchen], unlinked: 2 };

        const { onProject, onCommand } = show([{ kind: 'note', note: { id: 'n1', who: 'donna', text: '', cards, createdAt: '2026-11-27T20:10:00Z' } }]);

        const card = screen.getByRole('button', { name: 'Open project Fibermade' });

        expect(within(card).getByText('7 open issues, 3 with a PR')).toBeTruthy();
        expect(within(card).getByText('#48 Passing')).toBeTruthy();
        expect(within(card).getByText('#51 Failing').closest('.ci-chip')?.getAttribute('data-ci')).toBe('failing');
        expect(within(card).getByText('#12 No CI')).toBeTruthy();

        // A project with no repo is only its name: nothing to open.
        expect(screen.getByText('Kitchen remodel')).toBeTruthy();
        expect(screen.queryByRole('button', { name: 'Open project Kitchen remodel' })).toBeNull();

        await user.click(card);
        expect(onProject).toHaveBeenCalledExactlyOnceWith(fibermade);

        expect(screen.getByText("2 repos aren't in a project.")).toBeTruthy();
        await user.click(screen.getByRole('button', { name: '/repos' }));
        expect(onCommand).toHaveBeenCalledExactlyOnceWith('/repos');
    });

    it('offers each thing a lookup found, under what Donna asked, and opens the one tapped', async () => {
        const user = userEvent.setup();
        const cards = {
            kind: 'matches' as const,
            matches: [
                { type: 'document' as const, id: 2, title: 'docs/launch.md', repository: 'fibermade-app' },
                { type: 'document' as const, id: 3, title: 'docs/launch-checklist.md', repository: 'fibermade-website' },
            ],
        };

        const { onOpen } = show([{ kind: 'note', note: { id: 'n1', who: 'donna', text: 'Two docs match. Which one?', cards, createdAt: '2026-11-27T20:10:00Z' } }]);

        expect(screen.getByText('Two docs match. Which one?')).toBeTruthy();

        await user.click(screen.getByRole('button', { name: 'Open doc docs/launch-checklist.md in fibermade-website' }));

        expect(onOpen).toHaveBeenCalledExactlyOnceWith({ kind: 'document', id: 3 });
    });
});

describe('a message the server refused', () => {
    // Its files were already sent, or are gone: sending it again would be refused again.
    it('says why and offers to remove it, instead of a retry that can never work', async () => {
        const user = userEvent.setup();
        const { onRetrySend, onDiscardSend } = show([
            {
                kind: 'outbox',
                item: { key: 'k1', body: 'Here it is.', files: [], createdAt: '2026-11-27T20:05:00Z', state: 'failed', refused: 'One of those files can’t be attached.' },
            },
        ]);

        expect(screen.queryByText('Not delivered. Tap to retry')).toBeNull();

        await user.click(screen.getByRole('button', { name: 'Not sent. One of those files can’t be attached. Tap to remove it.' }));

        expect(onDiscardSend).toHaveBeenCalledExactlyOnceWith('k1');
        expect(onRetrySend).not.toHaveBeenCalled();
    });
});

describe('eval mode', () => {
    // Story 1: every message said in eval mode, his and hers, has a border; nothing else does.
    it('draws a border on the bubbles said in eval mode, both people’s, and on no others', () => {
        const said = message('josh', ['That reply ran long.'], []);
        const answered = message('donna', ['Noted.', 'Next one?'], []);
        const ordinary = message('donna', ['Back to normal.'], []);

        if (said.kind === 'message' && answered.kind === 'message') {
            said.message.eval = true;
            answered.message.eval = true;
        }

        show([said, answered, ordinary]);

        const bordered = (text: string) => screen.getByText(text).closest('.bubble')?.getAttribute('data-eval');

        expect([bordered('That reply ran long.'), bordered('Noted.'), bordered('Next one?')]).toEqual(['true', 'true', 'true']);
        expect(bordered('Back to normal.')).toBe('false');
    });
});
