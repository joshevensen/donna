import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { AppHeader } from "./AppHeader";

/*
 | Task 38, AC-7: the header over the lists. The icon on the left, and today,
 | month to date and projected on the right, separated by bars, read to a
 | screen reader as one sentence. Nothing in it is tappable.
 */

describe("AppHeader", () => {
    it("shows the three figures with bars between them, read as one sentence, and offers nothing to tap", () => {
        const { container } = render(
            <AppHeader
                costs={{ today: "0.42", cycle: "12.30", projected: "42.37" }}
            />,
        );

        const figures = screen.getByLabelText(
            "Spent today $0.42, month to date $12.30, projected for the month $42.37",
        );

        expect(figures.textContent?.replace(/\s+/g, "")).toBe(
            "$0.42|$12.30|$42.37",
        );
        expect(container.querySelector("header svg")).not.toBeNull();
        expect(screen.queryAllByRole("button")).toEqual([]);
        expect(screen.queryAllByRole("link")).toEqual([]);
    });

    it("shows $0.00 three times before the server has said", () => {
        render(<AppHeader costs={null} />);

        const figures = screen.getByLabelText(
            "Spent today $0.00, month to date $0.00, projected for the month $0.00",
        );

        expect(figures.textContent?.replace(/\s+/g, "")).toBe(
            "$0.00|$0.00|$0.00",
        );
    });
});
