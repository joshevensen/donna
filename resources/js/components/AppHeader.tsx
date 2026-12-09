import type { Costs } from '../api/types';
import { costFigures, costsLabel } from '../lib/costs';

/**
 * The one bar there is: the icon, and what Donna has cost (today, month to
 * date, projected for the month). Over the lists on a wide screen, at the
 * top of the screen on a phone. Nothing in it is tappable; a screen reader
 * hears the figures as one sentence.
 */
export function AppHeader({ costs }: { costs: Costs | null }) {
    const [today, month, projected] = costFigures(costs);

    return (
        <header className="app-header">
            {/* public/icon.svg's artwork, drawn here so nothing is fetched. */}
            <span className="app-header__icon" aria-hidden="true">
                <svg viewBox="0 0 512 512" width="28" height="28">
                    <rect width="512" height="512" fill="#7B2CBF" />
                    <path d="M0 115L100 150L56 195L256 420L456 195L412 150L512 115V512H0Z" fill="#3C096C" />
                    <path d="M166 0H346C332 120 292 230 256 305C220 230 180 120 166 0Z" fill="#F4EBE1" />
                </svg>
            </span>
            {/* An image of text, as far as a screen reader goes: a paragraph's own label isn't reliably read. */}
            <p className="app-header__costs" role="img" aria-label={costsLabel(costs)}>
                <span aria-hidden="true">
                    {today}
                    <span className="app-header__sep">|</span>
                    {month}
                    <span className="app-header__sep">|</span>
                    {projected}
                </span>
            </p>
        </header>
    );
}
