import { useEffect, useId, useRef, useState } from 'react';
import type { Approval } from '../api/types';
import { approvalView } from '../lib/approvals';
import { agoLabel } from '../lib/repos';
import { AlertIcon, CheckIcon } from './icons';

interface Props {
    approval: Approval;
    timeZone: string;
    /** Send the tap. Comes back with the approval as it now stands. */
    decide: (id: number, decision: 'approve' | 'decline') => Promise<Approval>;
}

/**
 * What Donna wants to do outside herself, under her reply: one line saying
 * what and where, the exact text she will post, and Approve and Decline.
 * Nothing happens until the tap, and there is no editing here: a different
 * wording is asked for in the chat. After the tap the card says what happened.
 */
export function ApprovalCard({ approval, timeZone, decide }: Props) {
    const [busy, setBusy] = useState<'approve' | 'decline' | null>(null);
    const [note, setNote] = useState<string | null>(null);
    const headingId = useId();
    const result = useRef<HTMLParagraphElement>(null);
    const tapped = useRef(false);

    // The button that was tapped is gone once the card is decided: focus goes to what happened,
    // so a keyboard or VoiceOver is left on the result and hears it, not dropped at the top of the page.
    useEffect(() => {
        if (tapped.current && approval.status !== 'pending') {
            tapped.current = false;
            result.current?.focus();
        }
    }, [approval.status]);

    // Trust taken back needs no tap: it is a line saying it happened.
    if (approval.type === 'trust.revoke') {
        return (
            <p className="approval-line">
                <CheckIcon size={14} />
                <span>{approval.summary}</span>
            </p>
        );
    }

    const view = approvalView(approval);

    const tap = async (decision: 'approve' | 'decline') => {
        setBusy(decision);
        setNote(null);
        tapped.current = true;

        try {
            await decide(approval.id, decision);
        } catch {
            // Nothing is known to have changed: the server runs an approval once, so tapping again is safe.
            setNote("That didn't reach me. Check your connection and tap again.");
        } finally {
            setBusy(null);
        }
    };

    return (
        <section className="approval" data-status={approval.status} aria-labelledby={headingId}>
            <header className="approval__head">
                <h3 className="approval__heading" id={headingId}>
                    {view.heading}
                </h3>
                <p className="approval__meta">
                    {view.detail !== null && <span className="approval__detail">{view.detail}</span>}
                    <span>{agoLabel(approval.proposed_at, timeZone)}</span>
                </p>
            </header>

            {approval.trust !== null && approval.type === 'trust.grant' && (
                <div className="approval__dots" aria-hidden="true">
                    {Array.from({ length: approval.trust.needed }, (_, index) => (
                        <span key={index} data-on={index < approval.trust!.approved} />
                    ))}
                </div>
            )}

            {approval.title !== null && <p className="approval__title">{approval.title}</p>}

            {/* The exact words, as plain text: nothing is rendered away, so nothing can hide in it. */}
            {approval.text !== null && approval.text !== '' && (
                <pre className="approval__text" tabIndex={view.long === null ? undefined : 0}>
                    {approval.text}
                </pre>
            )}

            {view.long !== null && <p className="approval__note approval__note--long">{view.long}</p>}

            {approval.labels !== null && (
                <ul className="approval__labels">
                    {approval.labels.add.map((label) => (
                        <li key={`add:${label}`}>
                            <span className="approval__verb">Add</span>
                            <span className="pill">{label}</span>
                        </li>
                    ))}
                    {approval.labels.remove.map((label) => (
                        <li key={`remove:${label}`}>
                            <span className="approval__verb">Remove</span>
                            <span className="pill">{label}</span>
                        </li>
                    ))}
                </ul>
            )}

            {view.notes.map((line) => (
                <p key={line} className="approval__note">
                    {line}
                </p>
            ))}

            {view.buttons !== null && (
                <div className="approval__buttons">
                    <button type="button" className="button" disabled={busy !== null} onClick={() => tap('approve')}>
                        {busy === 'approve' ? 'Working…' : view.buttons.approve}
                    </button>
                    <button type="button" className="button button--quiet" disabled={busy !== null} onClick={() => tap('decline')}>
                        {view.buttons.decline}
                    </button>
                </div>
            )}

            {view.result !== null && (
                <p className="approval__result" data-tone={view.result.tone} role="status" tabIndex={-1} ref={result}>
                    {view.result.tone === 'failed' ? <AlertIcon size={15} /> : view.result.tone === 'done' ? <CheckIcon size={15} /> : null}
                    <span>
                        {view.result.text}
                        {view.result.link !== null && (
                            <>
                                {' · '}
                                <a href={view.result.link} target="_blank" rel="noreferrer">
                                    View on GitHub
                                </a>
                            </>
                        )}
                    </span>
                </p>
            )}

            {note !== null && (
                <p className="approval__result" data-tone="failed" role="status">
                    <AlertIcon size={15} />
                    <span>{note}</span>
                </p>
            )}
        </section>
    );
}
