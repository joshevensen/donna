import { describe, expect, it } from 'vitest';
import { agoLabel, checkLine, dueLabel } from './repos';

const zone = 'America/Chicago';

// 2:00 PM on Saturday Nov 28 in Chicago.
const now = new Date('2026-11-28T20:00:00Z');

describe('agoLabel', () => {
    it.each([
        ['2026-11-28T19:59:40Z', 'just now'],
        ['2026-11-28T19:40:00Z', '20m ago'],
        ['2026-11-28T18:00:00Z', '2h ago'],
        // 12:30 AM the same day in Chicago.
        ['2026-11-28T06:30:00Z', '13h ago'],
        // 11:30 PM the evening before, in Chicago: a different day there, though the same one in UTC.
        ['2026-11-28T05:30:00Z', 'yesterday'],
        ['2026-11-21T16:00:00Z', 'Nov 21'],
        ['2025-08-03T16:00:00Z', 'Aug 3, 2025'],
    ])('says %s as %j', (moment, label) => {
        expect(agoLabel(moment, zone, now)).toBe(label);
    });
});

describe('dueLabel', () => {
    it('gives the date as written, and the year only when it is not this one', () => {
        expect(dueLabel('2026-12-05', zone, now)).toBe('due Dec 5');
        expect(dueLabel('2027-01-25', zone, now)).toBe('due Jan 25, 2027');
    });
});

describe('a check', () => {
    it.each([
        [{ state: 'failed', seconds: 120 }, 'Failed · 2m'],
        [{ state: 'passed', seconds: 18 }, 'Passed · 18s'],
        [{ state: 'passed', seconds: 3900 }, 'Passed · 1h 5m'],
        [{ state: 'passed', seconds: 0 }, 'Passed'],
        [{ state: 'passed', seconds: null }, 'Passed'],
        [{ state: 'running', seconds: 40 }, 'Running'],
        [{ state: 'skipped', seconds: null }, 'Skipped'],
    ] as const)('reads %j as %j', (check, line) => {
        expect(checkLine(check)).toBe(line);
    });
});
