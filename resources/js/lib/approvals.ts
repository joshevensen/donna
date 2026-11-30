import type { Approval } from '../api/types';

/*
 | What an approval card says, worked out from the approval alone. The card
 | shows exactly what Donna will do and waits for a tap; after the tap it
 | says what happened. Nothing here decides anything: the server did.
 */

export interface ApprovalView {
    /** The card's first line: what will be done, and where. */
    heading: string;
    /** Under the heading, in small type: what it is about, or how far along trust is. */
    detail: string | null;
    /** Shown while it waits: what a tap does, and why this one asks. */
    notes: string[];
    /** The two buttons, while it waits. */
    buttons: { approve: string; decline: string } | null;
    /** After a tap: what happened. */
    result: { tone: 'done' | 'dropped' | 'failed'; text: string; link: string | null } | null;
}

/** What "done" is called for each kind of thing. */
const DONE: Record<Approval['type'], string> = {
    'github.comment': 'Posted',
    'github.issue.create': 'Filed',
    'github.label': 'Changed',
    'trust.grant': 'Done. I won\'t ask before these here.',
    'trust.revoke': 'Done',
    'memory.forget': 'Forgotten',
};

/** What didn't happen, for each kind of thing. */
const NOT_DONE: Record<Approval['type'], string> = {
    'github.comment': 'Not posted.',
    'github.issue.create': 'Not created.',
    'github.label': 'Not changed.',
    'trust.grant': 'Not changed.',
    'trust.revoke': 'Not changed.',
    'memory.forget': 'Not forgotten.',
};

const DECLINED: Record<Approval['type'], string> = {
    'github.comment': 'Declined. Nothing was posted.',
    'github.issue.create': 'Declined. Nothing was created.',
    'github.label': 'Declined. Nothing was changed.',
    'trust.grant': 'Kept as it is. I\'ll keep asking.',
    'trust.revoke': 'Declined.',
    'memory.forget': 'Declined. Nothing was forgotten.',
};

function waitingNotes(approval: Approval): string[] {
    const notes: string[] = [];

    switch (approval.type) {
        case 'github.comment':
            notes.push('Nothing is posted until you tap Approve. It will be posted by the Donna GitHub App, not under your name.');
            break;
        case 'github.issue.create':
            notes.push('Nothing is created until you tap Approve. It will be filed by the Donna GitHub App.');
            break;
        case 'github.label':
            notes.push('These labels are in the set Orc defines and exist in this repo. Nothing changes until you tap Approve.');
            break;
        case 'trust.grant':
            notes.push(
                'Other repos keep asking until they\'ve earned it too. I\'d still ask when something mentions someone, and I\'d tell you in one line after each one.',
                'Tell me any time to start asking again. That takes effect at once, with no tap.',
            );
            break;
        case 'memory.forget':
            notes.push('I read something from GitHub or the web in this reply, so I\'m checking before I forget this for good.');
            break;
        default:
            break;
    }

    if (approval.pings.length > 0) {
        notes.push(`Mentions ${approval.pings.join(', ')}, so this one always needs a tap, even with trust.`);
    } else if (approval.public && (approval.type === 'github.comment' || approval.type === 'github.issue.create')) {
        notes.push('Public repo: anyone can read what I post here, so comments and issues always wait for your tap.');
    }

    return notes;
}

export function approvalView(approval: Approval): ApprovalView {
    const trusting = approval.type === 'trust.grant' && approval.trust !== null;

    const heading = trusting ? `Stop asking before ${approval.trust!.doing} in ${approval.repository ?? 'this repo'}?` : approval.summary;

    const detail = trusting
        ? `${Math.min(approval.trust!.approved, approval.trust!.needed)} of ${approval.trust!.needed} approved as written`
        : approval.subject;

    const buttons = trusting ? { approve: 'Stop asking', decline: 'Keep asking' } : { approve: approval.type === 'memory.forget' ? 'Forget it' : 'Approve', decline: 'Decline' };

    switch (approval.status) {
        case 'pending':
            return { heading, detail, notes: waitingNotes(approval), buttons, result: null };

        case 'executing':
            return { heading, detail, notes: [], buttons: null, result: { tone: 'done', text: 'Working on it…', link: null } };

        case 'executed':
            return { heading, detail, notes: [], buttons: null, result: { tone: 'done', text: DONE[approval.type], link: approval.url } };

        case 'declined':
            return { heading, detail, notes: [], buttons: null, result: { tone: 'dropped', text: DECLINED[approval.type], link: null } };

        case 'superseded':
            return { heading, detail, notes: [], buttons: null, result: { tone: 'dropped', text: 'Replaced by a newer draft', link: null } };

        case 'failed':
            return {
                heading,
                detail,
                notes: [],
                buttons: null,
                result: { tone: 'failed', text: `${NOT_DONE[approval.type]} ${approval.error ?? 'Something went wrong.'}`, link: null },
            };
    }
}
