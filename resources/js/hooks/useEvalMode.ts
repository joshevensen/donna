import { useCallback } from 'react';
import { api } from '../api/client';
import type { Me, Message } from '../api/types';

interface Options {
    me: Me;
    /** Keep the Me the server returned, so every part of the app sees the mode. */
    signedIn: (me: Me) => void;
    /** Show messages the server returned at once, without waiting for a poll. */
    take: (messages: Message[]) => void;
    addNote: (text: string) => void;
}

/**
 * `/eval`: turn eval mode the other way. The mode lives on the server, so
 * every device agrees. Turning it on comes back with Donna's line saying
 * what is waiting, a real message, shown at once; turning it off is said
 * on this device only.
 */
export function useEvalMode({ me, signedIn, take, addNote }: Options): () => Promise<void> {
    return useCallback(
        () =>
            api
                .setEval(!me.eval)
                .then(({ me: updated, message }) => {
                    signedIn(updated);

                    if (message !== null) {
                        take([message]);
                    } else if (!updated.eval) {
                        addNote('Out of eval mode.');
                    }
                })
                .catch(() => addNote('I couldn’t change eval mode. Try again.')),
        [me.eval, signedIn, take, addNote],
    );
}
