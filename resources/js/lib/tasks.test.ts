import { describe, expect, it } from 'vitest';
import type { CodeTaskStatus, CodeTaskSummary } from '../api/types';
import { groupTasks } from './tasks';

let next = 0;

function task(status: CodeTaskStatus, repository = 'donna', title = `Task ${++next}`): CodeTaskSummary {
    return { id: next, label: `Task ${next}`, title, status, repository: { id: 1, name: repository }, pull_request: null };
}

describe('groupTasks', () => {
    it('lists only the active statuses for /tasks, and only drafts and ideas for /drafts', () => {
        const all = (['idea', 'draft', 'ready', 'building', 'blocked', 'review', 'revise', 'done', 'dropped'] as const).map((status) => task(status));

        const titles = (list: 'active' | 'drafts') => groupTasks(all, list).flatMap((repo) => repo.groups.flatMap((group) => group.tasks.map((item) => item.status)));

        expect(titles('active').sort()).toEqual(['blocked', 'building', 'ready', 'review', 'revise']);
        expect(titles('drafts').sort()).toEqual(['draft', 'idea']);
    });

    it('groups /tasks by repo, then by status in the order review, blocked, building, ready, keeping the queue order inside', () => {
        const tasks = [task('ready', 'fibermade', 'a'), task('building', 'donna', 'b'), task('review', 'fibermade', 'c'), task('ready', 'donna', 'd'), task('blocked', 'donna', 'e'), task('ready', 'fibermade', 'f')];

        expect(groupTasks(tasks, 'active').map((repo) => [repo.repository, repo.groups.map((group) => [group.title, group.tasks.map((item) => item.title)])])).toEqual([
            ['donna', [['Blocked', ['e']], ['Building', ['b']], ['Ready', ['d']]]],
            ['fibermade', [['Review', ['c']], ['Ready', ['a', 'f']]]],
        ]);
    });

    it('groups /drafts by repo alone, with no status headings', () => {
        const tasks = [task('idea', 'fibermade', 'a'), task('draft', 'donna', 'b'), task('idea', 'donna', 'c')];

        expect(groupTasks(tasks, 'drafts').map((repo) => [repo.repository, repo.groups.map((group) => [group.title, group.tasks.map((item) => item.title)])])).toEqual([
            ['donna', [[null, ['b', 'c']]]],
            ['fibermade', [[null, ['a']]]],
        ]);
    });

    it('is empty when nothing belongs in the list', () => {
        expect(groupTasks([task('done'), task('draft')], 'active')).toEqual([]);
        expect(groupTasks([task('ready'), task('dropped')], 'drafts')).toEqual([]);
        expect(groupTasks([], 'active')).toEqual([]);
    });
});
