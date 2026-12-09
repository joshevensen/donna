import { describe, expect, it } from "vitest";
import { costFigures, costsLabel } from "./costs";

/*
 | Task 38, AC-7: the header's three figures, today, month to date and
 | projected for the month, and what a screen reader hears for them.
 */

const costs = { today: "0.42", cycle: "12.30", projected: "42.37" };

describe("costFigures", () => {
    it("gives today, month to date and projected as dollars, in that order", () => {
        expect(costFigures(costs)).toEqual(["$0.42", "$12.30", "$42.37"]);
    });

    it("shows $0.00 three times before the server has said, as for an empty month", () => {
        expect(costFigures(null)).toEqual(["$0.00", "$0.00", "$0.00"]);
    });
});

describe("costsLabel", () => {
    it.each([
        [
            costs,
            "Spent today $0.42, month to date $12.30, projected for the month $42.37",
        ],
        [
            { today: "0.00", cycle: "0.00", projected: "0.00" },
            "Spent today $0.00, month to date $0.00, projected for the month $0.00",
        ],
        [
            null,
            "Spent today $0.00, month to date $0.00, projected for the month $0.00",
        ],
    ])("reads %j in words", (given, label) => {
        expect(costsLabel(given)).toBe(label);
    });
});
