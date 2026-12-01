import { describe, expect, it } from 'vitest';
import type { Approval } from '../api/types';
import { approvalView } from './approvals';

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
        proposed_at: '2026-11-30T15:00:00Z',
        decided_at: null,
        ...overrides,
    };
}

describe('approvalView', () => {
    // After a tap the card says what happened, and there is nothing left to tap.
    it.each([
        [{ status: 'executed', url: 'https://github.com/x/y/issues/42#issuecomment-99' }, 'done', 'Posted'],
        [{ status: 'executed', type: 'github.issue.create' }, 'done', 'Filed'],
        [{ status: 'executing' }, 'working', 'Working on it…'],
        [{ status: 'declined' }, 'dropped', 'Declined. Nothing was posted.'],
        [{ status: 'declined', type: 'trust.grant', trust: { doing: 'commenting', approved: 3, needed: 10 } }, 'dropped', "Kept as it is. I'll keep asking."],
        [{ status: 'superseded' }, 'dropped', 'Replaced by a newer draft'],
        [{ status: 'failed', error: '#42 no longer exists on GitHub.' }, 'failed', 'Not posted. #42 no longer exists on GitHub.'],
        [{ status: 'failed', type: 'github.label', error: "Orc hasn't defined any labels yet." }, 'failed', "Not changed. Orc hasn't defined any labels yet."],
        // Nobody knows whether these went through, so the card never says they didn't.
        [{ status: 'failed', unknown: true, error: "Unknown whether it was posted: check GitHub. I won't send it again." }, 'failed', "Unknown whether it was posted: check GitHub. I won't send it again."],
        [{ status: 'failed', unknown: true, type: 'github.label', error: 'Only part of it went through (added ready), then: GitHub refused it.' }, 'failed', 'Only part of it went through (added ready), then: GitHub refused it.'],
    ] as const)('says what happened to one that is %j', (state, tone, text) => {
        const view = approvalView(approval(state as Partial<Approval>));

        expect(view.result).toMatchObject({ tone, text });
        expect(view.buttons).toBeNull();
    });

    it('says why one asks even where she is trusted: a mention, or a public repo', () => {
        expect(approvalView(approval({ pings: ['@sam'] })).notes).toContain('Mentions @sam, so this one always needs a tap, even with trust.');
        expect(approvalView(approval({ public: true })).notes.join(' ')).toMatch(/Public repo: anyone can read what I post here/);
        expect(approvalView(approval({ public: true, type: 'github.label' })).notes.join(' ')).not.toMatch(/Public repo/);
    });

    // A long draft scrolls inside its box: the card says so, so nothing below the fold is approved unread.
    it('says when a draft is too long to be seen whole', () => {
        expect(approvalView(approval()).long).toBeNull();
        expect(approvalView(approval({ text: `Fine.\n${'\n'.repeat(30)}And the part that matters.` })).long).toBe('This is long (32 lines). Scroll the box to read all of it before you tap.');
        expect(approvalView(approval({ text: 'word '.repeat(200) })).long).toMatch(/This is long \(1 line\)/);
    });

    it('asks to stop asking as a question, with the count capped at what earns it', () => {
        const view = approvalView(approval({ type: 'trust.grant', subject: null, text: null, trust: { doing: 'commenting', approved: 14, needed: 10 } }));

        expect(view).toMatchObject({
            heading: 'Stop asking before commenting in fibermade-app?',
            detail: '10 of 10 approved as written',
            buttons: { approve: 'Stop asking', decline: 'Keep asking' },
        });
    });
});
