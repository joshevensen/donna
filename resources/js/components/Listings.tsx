import type { LookupMatch } from '../api/types';
import type { ViewTarget } from '../lib/viewing';
import { FileIcon } from './icons';

/*
 | What a lookup that found several things answers with: cards inside one of
 | Donna's bubbles, as the server sent them when he asked. Nothing here
 | calls a model.
 */

/** What `/doc` found when it found more than one doc: a card each, to choose from. */
export function MatchListing({ matches, onOpen }: { matches: LookupMatch[]; onOpen: (target: ViewTarget) => void }) {
    return (
        <div className="file-listing__group">
            {matches.map((match) => (
                <button
                    key={`${match.type}:${match.id}`}
                    type="button"
                    className="repo-card"
                    aria-label={`Open doc ${match.title} in ${match.repository}`}
                    onClick={() => onOpen({ kind: match.type, id: match.id })}
                >
                    <span className="repo-card__icon">
                        <FileIcon size={20} />
                    </span>
                    <span className="repo-card__text">
                        <span className="repo-card__name" data-mono="true">
                            {match.title}
                        </span>
                        <span className="repo-card__line">{match.repository}</span>
                    </span>
                </button>
            ))}
        </div>
    );
}
