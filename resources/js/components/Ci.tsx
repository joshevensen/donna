import type { CiResult } from '../api/types';
import { ciWord } from '../lib/repos';
import { CheckIcon, CrossIcon, RunningIcon } from './icons';

/** The mark beside CI's word: a check, a cross or a dashed ring. Nothing when there is no CI. */
export function CiMark({ ci, size = 14 }: { ci: CiResult; size?: number }) {
    switch (ci) {
        case 'passing':
            return <CheckIcon size={size} />;
        case 'failing':
            return <CrossIcon size={size} />;
        case 'running':
            return <RunningIcon size={size} />;
        case 'none':
            return null;
    }
}

/**
 * A pull request's CI as a small pill: its mark and words. Failing is outlined
 * in Error with an Error cross, and still says "Failing": never color alone.
 */
export function CiChip({ ci, label }: { ci: CiResult; label?: string }) {
    return (
        <span className="ci-chip" data-ci={ci}>
            <CiMark ci={ci} />
            <span>{label ?? ciWord(ci)}</span>
        </span>
    );
}
