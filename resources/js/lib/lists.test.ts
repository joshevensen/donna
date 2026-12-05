import { describe, expect, it } from 'vitest';
import { applyEdit, continueList, shiftList } from './lists';

/** Type Enter at the `|` in the text; the result shows where the cursor ends up. */
function enter(marked: string): string | null {
    const at = marked.indexOf('|');
    const text = marked.replace('|', '');
    const edit = continueList(text, at, at);

    if (!edit) {
        return null;
    }

    const next = applyEdit(text, edit);

    return next.slice(0, edit.selection[0]) + '|' + next.slice(edit.selection[0]);
}

describe('continueList', () => {
    it.each([
        ['- one|', '- one\n- |'],
        ['* one|', '* one\n* |'],
        ['  - nested|', '  - nested\n  - |'],
        ['1. one|', '1. one\n2. |'],
        ['9. nine|', '9. nine\n10. |'],
        ['- [ ] todo|', '- [ ] todo\n- [ ] |'],
        ['- [x] done|', '- [x] done\n- [ ] |'],
        ['- first\n- sec|ond', '- first\n- sec\n- |ond'],
    ])('continues %j', (typed, result) => {
        expect(enter(typed)).toBe(result);
    });

    it.each([
        ['- |', '|'],
        ['a\n  1. |', 'a\n|'],
        ['- [ ] |', '|'],
    ])('ends the list on an empty item %j', (typed, result) => {
        expect(enter(typed)).toBe(result);
    });

    it.each(['plain line|', '|- one', '-no space|', ''])('leaves %j to the browser', (typed) => {
        expect(enter(typed)).toBeNull();
    });

    it('leaves a selection to the browser', () => {
        expect(continueList('- one', 2, 4)).toBeNull();
    });
});

describe('shiftList', () => {
    it('indents and outdents the line the cursor is on', () => {
        const indented = shiftList('- one', 5, 5, false)!;

        expect(applyEdit('- one', indented)).toBe('  - one');
        expect(indented.selection).toEqual([7, 7]);

        const outdented = shiftList('  - one', 7, 7, true)!;

        expect(applyEdit('  - one', outdented)).toBe('- one');
        expect(outdented.selection).toEqual([5, 5]);
    });

    it('moves every list line a selection touches, and only those', () => {
        const text = 'intro\n- a\n- b';
        const edit = shiftList(text, 0, text.length, false)!;

        expect(applyEdit(text, edit)).toBe('intro\n  - a\n  - b');
    });

    it('has nothing to do at the left edge, so no edit is made', () => {
        expect(shiftList('- one', 3, 3, true)).toBeNull();
    });

    it('indents a numbered item far enough to nest under its parent', () => {
        expect(applyEdit('1. one', shiftList('1. one', 6, 6, false)!)).toBe('   1. one');
    });

    it('leaves a line that is not a list to the browser', () => {
        expect(shiftList('plain', 2, 2, false)).toBeNull();
    });
});
