import type { Costs } from '../api/types';

/*
 | The header's three figures: spent today, month to date, and where the
 | month is heading. The server works them out; this only writes them as
 | dollars, and as the sentence a screen reader hears.
 */

/** Today, month to date and projected, as "$0.42". $0.00 three times before the server has said. */
export function costFigures(costs: Costs | null): [today: string, month: string, projected: string] {
    return [`$${costs?.today ?? '0.00'}`, `$${costs?.cycle ?? '0.00'}`, `$${costs?.projected ?? '0.00'}`];
}

/** The figures in words: "Spent today $0.42, month to date $12.30, projected for the month $42.37". */
export function costsLabel(costs: Costs | null): string {
    const [today, month, projected] = costFigures(costs);

    return `Spent today ${today}, month to date ${month}, projected for the month ${projected}`;
}
