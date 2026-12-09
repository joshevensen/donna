import { type MouseEvent, type Ref, type RefObject, useCallback, useEffect, useImperativeHandle, useLayoutEffect, useRef, useState } from 'react';
import type { AppAction, Approval, Source } from '../api/types';
import { timeLabel } from '../lib/dates';
import type { PushResult } from '../lib/push';
import { type BubbleRow, bubbleRadius, isCodeOnly, type Row } from '../lib/timeline';
import type { ViewTarget } from '../lib/viewing';
import { ActionButton } from './ActionButton';
import { ApprovalCard } from './ApprovalCard';
import { FileCard } from './FileCard';
import { AlertIcon, RetryIcon } from './icons';
import { MatchListing } from './Listings';
import { Markdown } from './Markdown';

/** Closer to the newest message than this, and a new one scrolls into view. */
const NEAR_BOTTOM_PX = 120;

/** Closer to the oldest loaded message than this, and the next page is fetched. */
const NEAR_TOP_PX = 400;

export interface ThreadHandle {
    /** Jump to the newest message, e.g. after Josh sends one. */
    scrollToBottom: () => void;
}

interface Props {
    ref?: Ref<ThreadHandle>;
    rows: Row[];
    timeZone: string;
    /**
     * The page scrolls the messages, not the thread: two columns from 768px,
     * where the lists stay put beside it. On a phone the thread scrolls itself.
     */
    pageScroll?: boolean;
    hasOlder: boolean;
    loadingOlder: boolean;
    onLoadOlder: () => void;
    onRetrySend: (key: string) => void;
    onDiscardSend: (key: string) => void;
    onRetryReply: (id: number) => void;
    onShowSources: (sources: Source[]) => void;
    onOpenFile: (id: number) => void;
    /** Open something a lookup found, or one of her sources, in the viewer. */
    onOpen: (target: ViewTarget) => void;
    runAction: (type: AppAction['type']) => Promise<PushResult>;
    /** A tap on an approval card's Approve or Decline. */
    onDecide: (id: number, decision: 'approve' | 'decline') => Promise<Approval>;
}

/** What the page scrolls: the document. */
function page(): Element {
    return document.scrollingElement ?? document.documentElement;
}

/** How far the page is scrolled up from the newest message. */
function pageFromBottom(): number {
    return page().scrollHeight - window.innerHeight - window.scrollY;
}

/** What the thread showed, for the next render to tell what changed. */
interface Shown {
    /** The newest row. */
    lastKey: string;
    /** The oldest message. */
    firstKey: string;
    loadingOlder: boolean;
}

/**
 * From 768px the page scrolls the messages. A new message pulls the page down only when it was at the
 * bottom (or Josh just sent one), earlier messages coming in above leave what's on screen where it was,
 * and the thread growing for any other reason (an image loading, a bubble opening) keeps the page at
 * the bottom when it was there. Returns what jumps to the newest message.
 */
function usePageScroll(active: boolean, shown: Shown, thread: RefObject<HTMLDivElement | null>, maybeLoadOlder: () => void): () => void {
    // The page before this render: how tall, its scrollY, and how far that is from the newest message.
    // `shown` is null while the thread scrolls itself, so coming back starts at the bottom.
    const before = useRef<{ height: number; top: number; fromBottom: number; shown: Shown | null }>({ height: 0, top: 0, fromBottom: 0, shown: null });
    const jump = useRef(false);

    useLayoutEffect(() => {
        const previous = before.current;

        if (!active) {
            previous.shown = null;

            return;
        }

        const height = page().scrollHeight;

        if (previous.shown === null || (shown.lastKey !== previous.shown.lastKey && (jump.current || previous.fromBottom < NEAR_BOTTOM_PX))) {
            window.scrollTo(0, height);
        } else if (height !== previous.height && (shown.firstKey !== previous.shown.firstKey || shown.loadingOlder !== previous.shown.loadingOlder)) {
            // Earlier messages came in above: hold what's on screen still while the page grows over it.
            window.scrollTo(0, previous.top + (height - previous.height));
        }

        jump.current = false;
        before.current = { height: page().scrollHeight, top: window.scrollY, fromBottom: pageFromBottom(), shown };
    });

    // It is the page that says where he is reading.
    useEffect(() => {
        if (!active) {
            return;
        }

        const onPageScroll = () => {
            before.current.top = window.scrollY;
            before.current.fromBottom = pageFromBottom();
            maybeLoadOlder();
        };

        window.addEventListener('scroll', onPageScroll, { passive: true });

        return () => window.removeEventListener('scroll', onPageScroll);
    }, [active, maybeLoadOlder]);

    // The page's own anchoring is off (it fights the above), so a thread that grows without a render
    // here would slide the newest message under the pinned input.
    useEffect(() => {
        const element = thread.current;

        if (!active || !element) {
            return;
        }

        const observer = new ResizeObserver(() => {
            if (before.current.fromBottom < NEAR_BOTTOM_PX) {
                window.scrollTo(0, page().scrollHeight);
            }

            before.current.height = page().scrollHeight;
            before.current.top = window.scrollY;
            before.current.fromBottom = pageFromBottom();
        });

        observer.observe(element);

        return () => observer.disconnect();
    }, [active, thread]);

    return useCallback(() => {
        jump.current = true;
        window.scrollTo(0, page().scrollHeight);
    }, []);
}

/**
 * On a phone the thread scrolls itself, its column reversed: scrollTop is 0 at the newest message and
 * goes negative toward older ones, so earlier messages coming in above need nothing. A new message
 * pulls the view down only when it was near the bottom (or Josh just sent one).
 */
function useColumnScroll(active: boolean, lastKey: string, scroller: RefObject<HTMLDivElement | null>): { scrollToBottom: () => void; onScroll: () => void } {
    // The column before this render: how tall, and its scrollTop. `lastKey` is null while the page
    // scrolls the messages, so coming back starts at the bottom.
    const before = useRef<{ height: number; top: number; lastKey: string | null }>({ height: 0, top: 0, lastKey: null });
    const jump = useRef(false);

    useLayoutEffect(() => {
        const element = scroller.current;
        const previous = before.current;

        if (!active) {
            previous.lastKey = null;

            return;
        }

        if (!element) {
            return;
        }

        if (previous.lastKey === null) {
            element.scrollTop = 0;
        } else if (lastKey !== previous.lastKey) {
            if (jump.current || Math.abs(previous.top) < NEAR_BOTTOM_PX) {
                element.scrollTop = 0;
            } else {
                // Reading further up: hold what's on screen still while the new message lands below.
                element.scrollTop = previous.top - (element.scrollHeight - previous.height);
            }
        }

        jump.current = false;
        before.current = { height: element.scrollHeight, top: element.scrollTop, lastKey };
    });

    const scrollToBottom = useCallback(() => {
        jump.current = true;

        if (scroller.current) {
            scroller.current.scrollTop = 0;
        }
    }, [scroller]);

    const onScroll = useCallback(() => {
        if (active && scroller.current) {
            before.current.top = scroller.current.scrollTop;
        }
    }, [active, scroller]);

    return { scrollToBottom, onScroll };
}

export function Thread({
    ref,
    rows,
    timeZone,
    pageScroll = false,
    hasOlder,
    loadingOlder,
    onLoadOlder,
    onRetrySend,
    onDiscardSend,
    onRetryReply,
    onShowSources,
    onOpenFile,
    onOpen,
    runAction,
    onDecide,
}: Props) {
    const scroller = useRef<HTMLDivElement>(null);
    const thread = useRef<HTMLDivElement>(null);
    const [openKey, setOpenKey] = useState<string | null>(null);

    const lastKey = rows[rows.length - 1]?.key ?? '';

    // The oldest message shown. Date dividers don't count: an older message on the same day goes in under its divider.
    const firstKey = rows.find((row) => row.kind !== 'date')?.key ?? '';

    const maybeLoadOlder = useCallback(() => {
        const element = scroller.current;

        if (!element || !hasOlder || loadingOlder) {
            return;
        }

        const fromTop = pageScroll ? window.scrollY : element.scrollHeight - element.clientHeight - Math.abs(element.scrollTop);

        if (fromTop < NEAR_TOP_PX) {
            onLoadOlder();
        }
    }, [pageScroll, hasOlder, loadingOlder, onLoadOlder]);

    const pageToBottom = usePageScroll(pageScroll, { lastKey, firstKey, loadingOlder }, thread, maybeLoadOlder);
    const column = useColumnScroll(!pageScroll, lastKey, scroller);

    useImperativeHandle(ref, () => ({ scrollToBottom: pageScroll ? pageToBottom : column.scrollToBottom }));

    // A first page that doesn't fill the screen can't be scrolled, so fetch the next one unasked.
    useLayoutEffect(maybeLoadOlder);

    const onScroll = () => {
        column.onScroll();
        maybeLoadOlder();
    };

    return (
        <div className="messages" ref={scroller} onScroll={onScroll}>
            <div className="thread" ref={thread}>
                {loadingOlder && <div className="thread__older">Loading earlier messages…</div>}
                {rows.map((row) => {
                    switch (row.kind) {
                        case 'date':
                            return (
                                <div key={row.key} className="date-divider">
                                    {row.label}
                                </div>
                            );

                        case 'reply-failed':
                            return (
                                <div key={row.key} className="reply-failed" role="alert">
                                    <AlertIcon />
                                    <span>Donna couldn&rsquo;t reply.</span>
                                    <button type="button" className="reply-failed__retry" onClick={() => onRetryReply(row.replyId)}>
                                        Try again
                                    </button>
                                    {/* Nothing she posts is silent, even when the reply that would have said so never came. */}
                                    {row.did.length > 0 && (
                                        <div className="reply-failed__did">
                                            <span>Before it failed she had already done this:</span>
                                            <Markdown text={row.did.join('\n\n')} />
                                        </div>
                                    )}
                                </div>
                            );

                        case 'typing':
                            return (
                                <div key={row.key} className="row" data-who="donna" data-first={!row.joins} role="status" aria-label="Donna is typing">
                                    <div className="typing" style={{ borderRadius: row.joins ? bubbleRadius('donna', 'last') : bubbleRadius('donna', 'single') }}>
                                        <span className="typing__dot" />
                                        <span className="typing__dot" />
                                        <span className="typing__dot" />
                                    </div>
                                </div>
                            );

                        case 'bubble':
                            return (
                                <Bubble
                                    key={row.key}
                                    row={row}
                                    open={openKey === row.key}
                                    time={timeLabel(row.createdAt, timeZone)}
                                    timeZone={timeZone}
                                    onToggle={() => setOpenKey((current) => (current === row.key ? null : row.key))}
                                    onRetrySend={onRetrySend}
                                    onDiscardSend={onDiscardSend}
                                    onShowSources={onShowSources}
                                    onOpenFile={onOpenFile}
                                    onOpen={onOpen}
                                    runAction={runAction}
                                    onDecide={onDecide}
                                />
                            );
                    }
                })}
            </div>
        </div>
    );
}

interface BubbleProps {
    row: BubbleRow;
    open: boolean;
    time: string;
    timeZone: string;
    onToggle: () => void;
    onRetrySend: (key: string) => void;
    onDiscardSend: (key: string) => void;
    onShowSources: (sources: Source[]) => void;
    onOpenFile: (id: number) => void;
    onOpen: (target: ViewTarget) => void;
    runAction: (type: AppAction['type']) => Promise<PushResult>;
    onDecide: (id: number, decision: 'approve' | 'decline') => Promise<Approval>;
}

function Bubble({ row, open, time, timeZone, onToggle, onRetrySend, onDiscardSend, onShowSources, onOpenFile, onOpen, runAction, onDecide }: BubbleProps) {
    const failed = row.outbox?.state === 'failed';
    const count = row.sources.length;

    // What Josh attached rides at the top of his bubble; what Donna touched sits under her reply.
    const attached = row.who === 'josh' ? row.files : [];
    const touched = row.who === 'donna' ? row.files : [];

    // A tap on the bubble shows its time. Not when the tap was on a link or the copy button,
    // and not when it was the end of selecting some text.
    const onClick = (event: MouseEvent<HTMLDivElement>) => {
        if ((event.target as HTMLElement).closest('a, button, .code-block') || window.getSelection()?.toString()) {
            return;
        }

        onToggle();
    };

    return (
        <div className="row" data-who={row.who} data-first={row.position === 'single' || row.position === 'first'}>
            <div
                className="bubble"
                style={{ borderRadius: bubbleRadius(row.who, row.position) }}
                data-code-only={isCodeOnly(row.text)}
                data-sending={row.outbox?.state === 'sending'}
                data-eval={row.eval}
                data-cards={attached.length > 0 || row.cards !== null}
                onClick={onClick}
            >
                {attached.length > 0 && (
                    <div className="bubble__files">
                        {attached.map((file) => (
                            <FileCard key={file.id} file={file} surface="inset" thumbnail onOpen={onOpenFile} />
                        ))}
                    </div>
                )}
                {row.text !== '' && <Markdown text={row.text} />}
                {row.cards !== null && <MatchListing matches={row.cards.matches} onOpen={onOpen} />}
            </div>

            {!failed && (
                <button type="button" className="row__toggle" aria-expanded={open} onClick={onToggle}>
                    {open ? 'Hide the time' : row.who === 'donna' ? 'Show the time and sources' : 'Show the time'}
                </button>
            )}

            {failed && row.outbox && row.outbox.refused === undefined && (
                <button type="button" className="not-delivered" onClick={() => onRetrySend(row.outbox!.key)}>
                    <RetryIcon size={15} />
                    <span>Not delivered. Tap to retry</span>
                </button>
            )}

            {/* The server said no for good: trying again would get the same answer. */}
            {failed && row.outbox && row.outbox.refused !== undefined && (
                <button type="button" className="not-delivered" onClick={() => onDiscardSend(row.outbox!.key)}>
                    <AlertIcon size={15} />
                    <span>Not sent. {row.outbox.refused} Tap to remove it.</span>
                </button>
            )}

            {open && !failed && (
                <div className="row__info">
                    <span>{time}</span>
                    {count > 0 && (
                        <>
                            <span className="row__info-separator" aria-hidden="true">
                                ·
                            </span>
                            <button type="button" className="link-button" onClick={() => onShowSources(row.sources)}>
                                {count} {count === 1 ? 'source' : 'sources'}
                            </button>
                        </>
                    )}
                </div>
            )}

            {touched.length > 0 && (
                <div className="row__files">
                    {touched.map((file) => (
                        <FileCard key={file.id} file={file} surface="raised" onOpen={onOpenFile} />
                    ))}
                </div>
            )}

            {row.approvals.map((approval) => (
                <ApprovalCard key={approval.id} approval={approval} timeZone={timeZone} decide={onDecide} />
            ))}

            {row.actions.map((action) => (
                <ActionButton key={action.type} id={`${row.messageId}:${action.type}`} action={action} run={runAction} />
            ))}
        </div>
    );
}
