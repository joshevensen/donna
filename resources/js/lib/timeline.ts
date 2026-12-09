import type { AppAction, Approval, CodeTaskSummary, FileItem, LookupMatch, Message, ProjectSummary, RepositorySummary, Source } from '../api/types';
import { dateLabel, dayKey } from './dates';
import type { TaskList } from './tasks';
import { type CardFile, type FileState, withState } from './files';
import type { OutboxItem } from './storage';

/*
 | Turns what the app holds (messages from the server, sends that haven't
 | been confirmed, local notes) into the rows the thread draws: date
 | dividers, bubbles grouped into runs, the "couldn't reply" line, the dots.
 */

/**
 * What a command answered with when the answer is cards, not words: the
 * projects with their lines, the repos, the tasks, or what `/doc` found
 * when it found more than one.
 */
export type NoteCards =
    | { kind: 'projects'; projects: ProjectSummary[]; unlinked: number }
    | { kind: 'repos'; repos: RepositorySummary[] }
    | { kind: 'tasks'; list: TaskList; tasks: CodeTaskSummary[] }
    | { kind: 'matches'; matches: LookupMatch[] };

/** Something shown on this device only, like a command and its answer (the answer to /files carries the files). Never sent anywhere. */
export interface Note {
    id: string;
    /** Donna's answer, or the command Josh typed. */
    who: Who;
    text: string;
    /** The answer to /files: the files as they were when he asked. */
    files?: FileItem[];
    /** The answer to /projects, /repos or a lookup, as it was when he asked. */
    cards?: NoteCards;
    /** The id of the newest server message there was when this was made: it sits right after that one, and stays there. */
    after?: number;
    createdAt: string;
}

/** A file in the answer to /files, with when it arrived. */
export type ListedFile = CardFile & { created_at: string };

export type TimelineItem =
    | { kind: 'message'; message: Message; visibleBubbles?: number }
    | { kind: 'outbox'; item: OutboxItem }
    | { kind: 'note'; note: Note };

export type Who = 'josh' | 'donna';

/** Where a bubble sits in a run of bubbles from one sender. */
export type Position = 'single' | 'first' | 'middle' | 'last';

export interface BubbleRow {
    kind: 'bubble';
    key: string;
    who: Who;
    text: string;
    position: Position;
    createdAt: string;
    sources: Source[];
    /** Buttons she offered, drawn under the last bubble of the reply. */
    actions: AppAction[];
    /** What waits on Josh's tap, or was decided, drawn as cards under the last bubble of the reply. */
    approvals: Approval[];
    /**
     * File cards: what Josh attached, at the top of his bubble; what Donna
     * created, edited or opened, under the last bubble of her reply.
     */
    files: CardFile[];
    /** The answer to /files, drawn in place of text. */
    listing: ListedFile[] | null;
    /** The answer to /projects, /repos or a lookup, drawn under any text. */
    cards: NoteCards | null;
    /** The reply these belong to, to remember which buttons were used. */
    messageId: number | null;
    /** Set on a message that hasn't been delivered. */
    outbox: OutboxItem | null;
    /** Said in eval mode, or an eval run's report: drawn with a border. */
    eval: boolean;
}

export type Row =
    | { kind: 'date'; key: string; label: string }
    | BubbleRow
    | { kind: 'reply-failed'; key: string; replyId: number; did: string[] }
    | { kind: 'typing'; key: string; joins: boolean };

interface Options {
    timeZone: string;
    now: Date;
    typing: boolean;
    /** The latest known name and keep state of each file, laid over every card for it. */
    fileStates?: ReadonlyMap<number, FileState>;
}

const RADIUS = '20px';

/**
 * A bubble's corners, as CSS (top-left, top-right, bottom-right,
 * bottom-left). Every corner is round except where bubbles from one sender
 * meet: those are square, so a run reads as one bubble cut by thin lines.
 */
export function bubbleRadius(who: Who, position: Position): string {
    if (position === 'single') {
        return RADIUS;
    }

    const joinsAbove = position !== 'first';
    const joinsBelow = position !== 'last';

    return who === 'josh'
        ? `${RADIUS} ${joinsAbove ? '0' : RADIUS} ${joinsBelow ? '0' : RADIUS} ${RADIUS}`
        : `${joinsAbove ? '0' : RADIUS} ${RADIUS} ${RADIUS} ${joinsBelow ? '0' : RADIUS}`;
}

type Draft = Omit<BubbleRow, 'position'>;

function bubblesOf(item: TimelineItem, states: Options['fileStates']): Array<Draft | Extract<Row, { kind: 'reply-failed' }>> {
    if (item.kind === 'outbox') {
        return [
            {
                kind: 'bubble',
                key: `outbox:${item.item.key}`,
                who: 'josh',
                text: item.item.body,
                createdAt: item.item.createdAt,
                sources: [],
                actions: [],
                approvals: [],
                files: (item.item.files ?? []).map((file) => withState({ ...file, role: 'attached' as const, kept: false, deleted: false }, states)),
                listing: null,
                cards: null,
                messageId: null,
                outbox: item.item,
                eval: false,
            },
        ];
    }

    if (item.kind === 'note') {
        return [
            {
                kind: 'bubble',
                key: `note:${item.note.id}`,
                who: item.note.who,
                text: item.note.text,
                createdAt: item.note.createdAt,
                sources: [],
                actions: [],
                approvals: [],
                files: [],
                listing: item.note.files?.map((file) => withState(file, states)) ?? null,
                cards: item.note.cards ?? null,
                messageId: null,
                outbox: null,
                eval: false,
            },
        ];
    }

    const { message } = item;

    if (message.author === 'donna' && message.status === 'failed') {
        return [{ kind: 'reply-failed', key: `failed:${message.id}`, replyId: message.id, did: message.did ?? [] }];
    }

    // A reply she is still writing has no words yet: the dots stand in for it.
    if (message.status !== 'complete') {
        return [];
    }

    const files = (message.files ?? []).map((file) => withState(file, states));

    // A message of only files has no words, and so no bubbles. It still gets one, to hold its cards.
    const wordless = message.bubbles.length === 0 && files.length > 0;
    const texts = wordless ? [''] : message.bubbles;

    const visible = texts.slice(0, wordless ? 1 : (item.visibleBubbles ?? texts.length));
    const whole = visible.length === texts.length;

    // His files sit at the top of what he said; hers arrive under the end of her reply, with her buttons.
    const carriesFiles = (index: number): boolean => (message.author === 'josh' ? index === 0 : whole && index === visible.length - 1);

    return visible.map((text, index) => ({
        kind: 'bubble',
        key: `message:${message.id}:${index}`,
        who: message.author,
        text,
        createdAt: message.created_at,
        sources: message.sources,
        actions: whole && index === visible.length - 1 ? message.actions : [],
        approvals: whole && index === visible.length - 1 ? (message.approvals ?? []) : [],
        files: carriesFiles(index) ? files : [],
        listing: null,
        cards: null,
        messageId: message.id,
        outbox: null,
        eval: message.eval ?? false,
    }));
}

function createdAt(item: TimelineItem): string {
    return item.kind === 'message' ? item.message.created_at : item.kind === 'outbox' ? item.item.createdAt : item.note.createdAt;
}

export function buildRows(items: TimelineItem[], options: Options): Row[] {
    const rows: Array<Row | Draft> = [];
    let day: string | null = null;

    for (const item of items) {
        const entries = bubblesOf(item, options.fileStates);

        if (entries.length === 0) {
            continue;
        }

        const itemDay = dayKey(createdAt(item), options.timeZone);

        if (itemDay !== day) {
            day = itemDay;
            rows.push({ kind: 'date', key: `date:${itemDay}`, label: dateLabel(createdAt(item), options.timeZone, options.now) });
        }

        rows.push(...entries);
    }

    const last = rows[rows.length - 1];

    if (options.typing) {
        rows.push({ kind: 'typing', key: 'typing', joins: last?.kind === 'bubble' && last.who === 'donna' });
    }

    // The dots are one more of Donna's bubbles as far as the run's corners go.
    const sender = (row: Row | Draft | undefined): Who | null =>
        row?.kind === 'bubble' ? row.who : row?.kind === 'typing' ? 'donna' : null;

    return rows.map((row, index): Row => {
        if (row.kind !== 'bubble') {
            return row;
        }

        const joinsAbove = sender(rows[index - 1]) === row.who;
        const joinsBelow = sender(rows[index + 1]) === row.who;

        return {
            ...row,
            position: joinsAbove && joinsBelow ? 'middle' : joinsAbove ? 'last' : joinsBelow ? 'first' : 'single',
        };
    });
}

/** A bubble that is nothing but a code block gets a snugger frame. */
export function isCodeOnly(text: string): boolean {
    return /^(`{3,}|~{3,})[^\n]*\n[\s\S]*\n\1\s*$/.test(text.trim());
}
