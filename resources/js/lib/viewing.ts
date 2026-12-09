/*
 | What the viewer is showing. A file or a task opens by itself, and a task
 | can lead to a file attached to it, read-only; a repo can lead to one
 | of its issues, pull requests or docs, and an issue to the pull request
 | that closes it, so what is open is a short stack with a way back.
 */

export type ViewKind = 'file' | 'repo' | 'issue' | 'pull_request' | 'document' | 'task' | 'attachment';

export interface ViewTarget {
    kind: ViewKind;
    id: number;
}

/** One thing in the viewer, and the name of what it was opened from, for "Back to …". */
export interface ViewEntry {
    target: ViewTarget;
    /** Null for whatever was opened from the chat: it has Close, not Back. */
    from: string | null;
}

/** Stable while the entry stays where it is in the stack, so its view keeps its place when another opens over it. */
export function viewKey(entry: ViewEntry, depth: number): string {
    return `${depth}:${entry.target.kind}:${entry.target.id}`;
}
