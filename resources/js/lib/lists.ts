/*
 | Smart typing for markdown lists in the message field. Pure: given the text
 | and where the selection is, each function says what to replace, or null when
 | the key should do what it normally does.
 */

/** Replace `text.slice(from, to)` with `insert`, then select `selection`. */
export interface ListEdit {
    from: number;
    to: number;
    insert: string;
    selection: [start: number, end: number];
}

const ITEM = /^(\s*)([-*+]|\d+[.)])( +)(\[[ xX]\] +)?(.*)$/;

interface Item {
    indent: string;
    marker: string;
    box: string;
    content: string;
    /** Characters before the item's text: indent, marker, spaces, checkbox. */
    prefixLength: number;
}

function parse(line: string): Item | null {
    const match = ITEM.exec(line);

    if (!match) {
        return null;
    }

    const [, indent = '', marker = '', gap = '', box = '', content = ''] = match;

    return { indent, marker, box, content, prefixLength: indent.length + marker.length + gap.length + box.length };
}

function lineBounds(text: string, at: number): [number, number] {
    const start = text.lastIndexOf('\n', at - 1) + 1;
    const end = text.indexOf('\n', at);

    return [start, end === -1 ? text.length : end];
}

/** The marker for the item after this one: a number counts up, a bullet repeats. */
function nextMarker(marker: string): string {
    const number = /^(\d+)([.)])$/.exec(marker);

    return number ? `${Number(number[1]) + 1}${number[2]}` : marker;
}

/** Enter on a list line: the next item starts, or an empty item ends the list. */
export function continueList(text: string, start: number, end: number): ListEdit | null {
    if (start !== end) {
        return null;
    }

    const [lineStart, lineEnd] = lineBounds(text, start);
    const item = parse(text.slice(lineStart, lineEnd));

    if (!item || start - lineStart < item.prefixLength) {
        return null;
    }

    if (item.content.trim() === '' && start === lineEnd) {
        return { from: lineStart, to: lineEnd, insert: '', selection: [lineStart, lineStart] };
    }

    const insert = `\n${item.indent}${nextMarker(item.marker)} ${item.box === '' ? '' : '[ ] '}`;

    return { from: start, to: start, insert, selection: [start + insert.length, start + insert.length] };
}

/** How far a nested item sits in: under the text of its parent, which a number's marker pushes to three columns. */
function stepOf(item: Item): number {
    return /^\d/.test(item.marker) ? item.marker.length + 1 : 2;
}

/** Tab or Shift+Tab: every list line the selection touches moves one level. Null when none is a list line. */
export function shiftList(text: string, start: number, end: number, outdent: boolean): ListEdit | null {
    const [from] = lineBounds(text, start);
    const [, to] = lineBounds(text, end > start && text[end - 1] === '\n' ? end - 1 : end);
    const lines = text.slice(from, to).split('\n');

    if (!lines.some((line) => parse(line) !== null)) {
        return null;
    }

    let offset = 0;
    let startDelta = 0;
    let endDelta = 0;

    const moved = lines.map((line) => {
        const lineStart = from + offset;

        offset += line.length + 1;

        const item = parse(line);

        if (item === null) {
            return line;
        }

        const step = stepOf(item);
        const removed = outdent ? (new RegExp(`^(\\t| {1,${step}})`).exec(line)?.[0].length ?? 0) : 0;
        const next = outdent ? line.slice(removed) : ' '.repeat(step) + line;
        const delta = outdent ? -removed : step;

        if (start > lineStart) {
            startDelta += outdent ? -Math.min(removed, start - lineStart) : delta;
        }

        if (end > lineStart) {
            endDelta += outdent ? -Math.min(removed, end - lineStart) : delta;
        }

        return next;
    });

    const insert = moved.join('\n');

    // Nothing could move (a top-level item shifted out): leave the key alone.
    return insert === text.slice(from, to) ? null : { from, to, insert, selection: [start + startDelta, end + endDelta] };
}

/** The text after an edit, for when the browser can't make it in a way undo understands. */
export function applyEdit(text: string, edit: ListEdit): string {
    return text.slice(0, edit.from) + edit.insert + text.slice(edit.to);
}
