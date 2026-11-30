import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import type { Approval } from '../api/types';
import { ApprovalCard } from './ApprovalCard';

function approval(overrides: Partial<Approval> = {}): Approval {
    return {
        id: 12,
        type: 'github.comment',
        status: 'pending',
        summary: 'Comment on fibermade-app #42',
        repository: 'fibermade-app',
        public: false,
        subject: "Migrate a Shopify store's products and stock",
        title: null,
        text: 'Studio two goes first.',
        labels: null,
        pings: [],
        trust: null,
        url: null,
        error: null,
        unknown: false,
        supersedes_id: null,
        proposed_at: new Date().toISOString(),
        decided_at: null,
        ...overrides,
    };
}

function show(shown: Approval, decide = vi.fn<(id: number, decision: 'approve' | 'decline') => Promise<Approval>>()) {
    render(<ApprovalCard approval={shown} timeZone="America/Chicago" decide={decide} />);

    return { decide, card: () => screen.getByRole('region', { name: /./ }) };
}

describe('ApprovalCard', () => {
    // Story: under her reply is a card showing exactly what she will post and where, with Approve and Decline.
    it('shows what will be done, where, and the exact text, and sends the tap', async () => {
        const user = userEvent.setup();
        const { decide } = show(approval({ text: 'Studio two goes first.\n<!-- hidden -->' }));
        decide.mockResolvedValue(approval({ status: 'executed' }));

        expect(screen.getByRole('heading', { name: 'Comment on fibermade-app #42' })).toBeTruthy();
        expect(screen.getByText("Migrate a Shopify store's products and stock")).toBeTruthy();
        // Nothing is rendered away: what would be invisible on GitHub is visible here.
        expect(screen.getByText(/Studio two goes first\.\s+<!-- hidden -->/)).toBeTruthy();
        expect(screen.getByText(/Nothing is posted until you tap Approve/)).toBeTruthy();

        await user.click(screen.getByRole('button', { name: 'Approve' }));

        expect(decide).toHaveBeenCalledWith(12, 'approve');
    });

    it('sends a decline', async () => {
        const user = userEvent.setup();
        const { decide } = show(approval());
        decide.mockResolvedValue(approval({ status: 'declined' }));

        await user.click(screen.getByRole('button', { name: 'Decline' }));

        expect(decide).toHaveBeenCalledWith(12, 'decline');
    });

    // What each state says is `approvalView` (lib/approvals.test.ts); here, that the card shows it and moves focus to it.
    it('shows what happened after the tap, with nothing left to tap, and puts focus on it', async () => {
        const user = userEvent.setup();
        const decide = vi.fn<(id: number, decision: 'approve' | 'decline') => Promise<Approval>>().mockResolvedValue(approval({ status: 'executed' }));
        const { rerender } = render(<ApprovalCard approval={approval()} timeZone="America/Chicago" decide={decide} />);

        await user.click(screen.getByRole('button', { name: 'Approve' }));
        rerender(<ApprovalCard approval={approval({ status: 'executed', url: 'https://github.com/x/y/issues/42#issuecomment-99' })} timeZone="America/Chicago" decide={decide} />);

        expect(screen.getByRole('status').textContent).toBe('Posted · View on GitHub');
        expect(screen.queryByRole('button')).toBeNull();
        expect(document.activeElement).toBe(screen.getByRole('status'));
    });

    it('never says "Not posted" for one whose outcome is unknown', () => {
        show(approval({ status: 'failed', unknown: true, error: "Unknown whether it was posted: check GitHub. I won't send it again." }));

        expect(screen.getByRole('status').textContent).toBe("Unknown whether it was posted: check GitHub. I won't send it again.");
    });

    it('links a posted comment to where it is on GitHub', () => {
        show(approval({ status: 'executed', url: 'https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-99' }));

        expect(screen.getByRole('link', { name: 'View on GitHub' }).getAttribute('href')).toBe('https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-99');
    });

    it('shows a new issue with its title, and a label change as what is added and removed', () => {
        const { unmount } = render(
            <ApprovalCard
                approval={approval({ type: 'github.issue.create', summary: 'New issue in fibermade-app: Import times out', subject: null, title: 'Import times out', text: '<!-- orc:idea -->\n## Goal\nCope with 180 products.' })}
                timeZone="America/Chicago"
                decide={vi.fn()}
            />,
        );

        expect(screen.getByText('Import times out')).toBeTruthy();
        expect(screen.getByText(/<!-- orc:idea -->/)).toBeTruthy();

        unmount();
        show(approval({ type: 'github.label', summary: 'Change labels on fibermade-app #42', text: null, labels: { add: ['ready'], remove: ['needs-info'] } }));

        const rows = screen.getAllByRole('listitem').map((row) => row.textContent);

        expect(rows).toEqual(['Addready', 'Removeneeds-info']);
    });

    // A mention always asks, and the card says why.
    it('says why a comment that mentions someone needs a tap even with trust', () => {
        show(approval({ text: '@sam is the export ready?', pings: ['@sam'] }));

        expect(screen.getByText('Mentions @sam, so this one always needs a tap, even with trust.')).toBeTruthy();
    });

    it('says a public repo always asks before a comment', () => {
        show(approval({ public: true }));

        expect(screen.getByText(/Public repo: anyone can read what I post here/)).toBeTruthy();
    });

    // Granting trust is its own card: only the tap grants it.
    it('asks whether to stop asking, with how many were approved as written', async () => {
        const user = userEvent.setup();
        const { decide } = show(
            approval({ type: 'trust.grant', summary: 'Stop asking before commenting in fibermade-app', subject: null, text: null, trust: { doing: 'commenting', approved: 10, needed: 10 } }),
        );
        decide.mockResolvedValue(approval({ type: 'trust.grant', status: 'executed' }));

        expect(screen.getByRole('heading', { name: 'Stop asking before commenting in fibermade-app?' })).toBeTruthy();
        expect(screen.getByText('10 of 10 approved as written')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Keep asking' })).toBeTruthy();

        await user.click(screen.getByRole('button', { name: 'Stop asking' }));

        expect(decide).toHaveBeenCalledWith(12, 'approve');
    });

    it('shows trust taken back as a line, with nothing to tap', () => {
        const { container } = render(
            <ApprovalCard approval={approval({ type: 'trust.revoke', status: 'executed', summary: 'Trust taken back: comments on fibermade-app' })} timeZone="America/Chicago" decide={vi.fn()} />,
        );

        expect(within(container).getByText('Trust taken back: comments on fibermade-app')).toBeTruthy();
        expect(screen.queryByRole('button')).toBeNull();
    });

    it('keeps the buttons and says so when the tap didn’t reach the server', async () => {
        const user = userEvent.setup();
        const { decide } = show(approval());
        decide.mockRejectedValue(new Error('offline'));

        await user.click(screen.getByRole('button', { name: 'Approve' }));

        expect(screen.getByRole('status').textContent).toMatch(/didn't reach me/);
        expect(screen.getByRole('button', { name: 'Approve' })).toHaveProperty('disabled', false);
    });
});
