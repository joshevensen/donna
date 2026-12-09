import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { MessageFile } from '../api/types';
import { buildRows, type TimelineItem } from '../lib/timeline';
import { Thread } from './Thread';

const now = new Date('2026-11-27T21:00:00Z');

function card(overrides: Partial<MessageFile> = {}): MessageFile {
    return { id: 7, name: 'stripe-payouts-nov.csv', kind: 'csv', role: 'attached', kept: false, deleted: false, size_bytes: 49_152, meta: { rows: 1284 }, note: null, ...overrides };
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
            runAction={vi.fn()}
        />,
    );

    return { onOpenFile, onRetrySend, onDiscardSend, onOpen };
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
});

describe('command answers drawn as cards', () => {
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
