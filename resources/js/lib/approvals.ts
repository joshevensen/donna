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
    result: { tone: 'done' | 'working' | 'dropped' | 'failed'; text: string; link: string | null } | null;
    /** Set when the exact text is long enough that some of it may sit below what the box shows. */
    long: string | null;
}

/** A draft longer than this, in lines or characters, may not all be on screen at once. */
const LONG_LINES = 12;
const LONG_CHARACTERS = 700;

/** What "done" is called for each kind of thing. */
const DONE: Record<Approval['type'], string> = {
    'github.comment': 'Posted',
    'github.issue.create': 'Filed',
    'github.label': 'Changed',
    'trust.grant': 'Done. I won\'t ask before these here.',
    'trust.revoke': 'Done',
    'memory.forget': 'Forgotten',
    'character.decide': 'Done. This is who I am from my next reply.',
    'code_task.ready': 'Ready. It\'s in the queue.',
    'code_task.go': 'Queued again.',
    'code_task.stop': 'Stopped. It waits for your go.',
    'eval.run': 'Started. The table comes when it finishes.',
};

/** What didn't happen, for each kind of thing. */
const NOT_DONE: Record<Approval['type'], string> = {
    'github.comment': 'Not posted.',
    'github.issue.create': 'Not created.',
    'github.label': 'Not changed.',
    'trust.grant': 'Not changed.',
    'trust.revoke': 'Not changed.',
    'memory.forget': 'Not forgotten.',
    'character.decide': 'Not changed.',
    'code_task.ready': 'Not marked ready.',
    'code_task.go': 'Not queued.',
    'code_task.stop': 'Not stopped.',
    'eval.run': 'Not started.',
};

const DECLINED: Record<Approval['type'], string> = {
    'github.comment': 'Declined. Nothing was posted.',
    'github.issue.create': 'Declined. Nothing was created.',
    'github.label': 'Declined. Nothing was changed.',
    'trust.grant': 'Kept as it is. I\'ll keep asking.',
    'trust.revoke': 'Declined.',
    'memory.forget': 'Declined. Nothing was forgotten.',
    'character.decide': 'Declined. I stay as I am.',
    'code_task.ready': 'Declined. It stays a draft.',
    'code_task.go': 'Declined. It stays where it is.',
    'code_task.stop': 'Declined. The run carries on.',
    'eval.run': 'Declined. Nothing was run or spent.',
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
            notes.push('Forgetting is for good, and it takes everything shown here. I\'m checking first because I read something from GitHub or the web on the way to this, or you said no to it lately.');
            break;
        case 'character.decide':
            notes.push('This would replace who I am, from my next reply. I read something from GitHub or the web on the way to it, so only your tap makes the change. Read all of it first.');
            break;
        case 'code_task.ready':
        case 'code_task.go':
        case 'code_task.stop':
            notes.push('Only you decide this. I read something from outside on the way to it (GitHub, the web, the code, or what a run sent), so I\'m checking it was you.');
            break;
        case 'eval.run':
            notes.push('This replays the cases on the Anthropic API and spends real money, so it always waits for your tap. The estimate is close, not exact.');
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

    const lines = (approval.text ?? '').split('\n').length;
    const long =
        approval.status === 'pending' && (lines > LONG_LINES || (approval.text ?? '').length > LONG_CHARACTERS)
            ? `This is long (${lines} ${lines === 1 ? 'line' : 'lines'}). Scroll the box to read all of it before you tap.`
            : null;

    const settled = (result: NonNullable<ApprovalView['result']>): ApprovalView => ({ heading, detail, notes: [], buttons: null, result, long: null });

    switch (approval.status) {
        case 'pending':
            return { heading, detail, notes: waitingNotes(approval), buttons, result: null, long };

        case 'executing':
            return settled({ tone: 'working', text: 'Working on it…', link: null });

        case 'executed':
            return settled({ tone: 'done', text: DONE[approval.type], link: approval.url });

        case 'declined':
            return settled({ tone: 'dropped', text: DECLINED[approval.type], link: null });

        case 'superseded':
            return settled({ tone: 'dropped', text: 'Replaced by a newer draft', link: null });

        case 'failed':
            // When nobody knows whether it happened, the card must not say that it didn't.
            return settled({
                tone: 'failed',
                text: approval.unknown ? (approval.error ?? 'Unknown whether it went through: check GitHub.') : `${NOT_DONE[approval.type]} ${approval.error ?? 'Something went wrong.'}`,
                link: null,
            });
    }
}
