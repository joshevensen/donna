import { renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { api } from '../api/client';
import type { Me, Message } from '../api/types';
import { useEvalMode } from './useEvalMode';

vi.mock('../api/client', async (original) => ({
    ...(await original<typeof import('../api/client')>()),
    api: { setEval: vi.fn() },
}));

const me: Me = { name: 'Josh', timezone: 'America/Chicago', discussion: false, eval: false, push: { configured: false, public_key: null } };

const greeting = { id: 9, author: 'donna', body: 'Eval mode. 2 candidates are waiting.', eval: true } as Message;

function toggle(current: Me) {
    const signedIn = vi.fn();
    const take = vi.fn();
    const addNote = vi.fn();
    const { result } = renderHook(() => useEvalMode({ me: current, signedIn, take, addNote }));

    return { run: result.current, signedIn, take, addNote };
}

describe('/eval', () => {
    beforeEach(() => vi.mocked(api.setEval).mockReset());

    // Story 1: typing /eval enters the mode, and again leaves it.
    it('turns eval mode on, keeps what the server says, and shows Donna’s line at once', async () => {
        vi.mocked(api.setEval).mockResolvedValue({ me: { ...me, eval: true }, message: greeting });
        const { run, signedIn, take, addNote } = toggle(me);

        await run();

        expect(api.setEval).toHaveBeenCalledWith(true);
        expect(signedIn).toHaveBeenCalledWith({ ...me, eval: true });
        expect(take).toHaveBeenCalledWith([greeting]);
        expect(addNote).not.toHaveBeenCalled();
    });

    it('turns it off again, and says so on this device', async () => {
        vi.mocked(api.setEval).mockResolvedValue({ me, message: null });
        const { run, take, addNote } = toggle({ ...me, eval: true });

        await run();

        expect(api.setEval).toHaveBeenCalledWith(false);
        expect(take).not.toHaveBeenCalled();
        expect(addNote).toHaveBeenCalledWith('Out of eval mode.');
    });
});
