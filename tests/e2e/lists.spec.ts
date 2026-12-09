import type { Page } from "@playwright/test";
import { daysAgo, expect, test } from "./support/test";

/*
 | Task 38: the read-only lists. On a phone they are tabs under a bottom tab
 | bar, with Chat the default; from 768px they are a fixed column on the left,
 | beside a chat with no header of its own. The header over the lists shows
 | what Donna has cost. Nothing here reaches Donna.
 */

const PLAN =
    "# Fibermade launch plan\n\n## Pricing\n\nFlat monthly plan for launch.";

const COSTS_LABEL =
    "Spent today $0.42, month to date $12.30, projected for the month $42.37";

async function box(page: Page, selector: string) {
    const found = await page.locator(selector).first().boundingBox();

    expect(found, `${selector} is on the page`).not.toBeNull();

    return found!;
}

test("on a phone: Chat by default, a tab bar of the lists, project cards full width, a task and a file open as full-screen sheets, and a reload opens Chat", async ({
    page,
    donna,
}, testInfo) => {
    test.skip(
        testInfo.project.name !== "phone",
        "The tab bar is the phone layout.",
    );

    donna.seedRepos();
    donna.file("launch-plan.md", PLAN, { kept: true });
    donna.said(
        "donna",
        "Morning. Fibermade has a pull request waiting on you.",
        daysAgo(0, "08:00"),
    );

    await page.goto("/");

    const screen = page.viewportSize()!;
    const tabs = page.getByRole("tablist", { name: "Donna" });
    const composer = page.getByLabel("Message Donna");

    // AC-3: Chat first, five tabs in order, and the composer on the Chat tab.
    await expect(tabs.getByRole("tab")).toHaveText([
        "Chat",
        "Projects",
        "Tasks",
        "Drafts",
        "Files",
    ]);
    await expect(tabs.getByRole("tab", { name: "Chat" })).toHaveAttribute(
        "aria-selected",
        "true",
    );
    await expect(
        page.getByText("Morning. Fibermade has a pull request waiting on you."),
    ).toBeVisible();
    await expect(composer).toBeVisible();

    // AC-7: the header's figures, read in words.
    await expect(page.getByLabel(COSTS_LABEL)).toBeVisible();

    // AC-3 and AC-10: a list tab shows that list and hides the composer; the cards are full width and open nothing.
    await tabs.getByRole("tab", { name: "Projects" }).click();

    await expect(tabs.getByRole("tab", { name: "Projects" })).toHaveAttribute(
        "aria-selected",
        "true",
    );
    await expect(composer).toBeHidden();
    await expect(page.getByText("Active", { exact: true })).toBeVisible();
    await expect(page.getByText("Parked", { exact: true })).toBeVisible();

    const fibermade = page.locator(".project-card", { hasText: "Fibermade" });

    await expect(fibermade).toContainText("The marketplace for indie dyers.");
    await expect(fibermade).toContainText("3 tasks · 1 draft");
    await expect(fibermade.locator(".project-card__repo")).toHaveText([
        "fibermade-app",
        "fibermade-website",
    ]);
    await expect(
        page.locator(".project-card", { hasText: "Kitchen remodel" }),
    ).toContainText("No tasks · no drafts");
    await expect(page.getByText("Not in a project")).toHaveCount(0);

    const card = (await fibermade.boundingBox())!;

    expect(card.width).toBeGreaterThanOrEqual(screen.width - 48);

    // AC-12 and AC-6: a task row opens the read-only task view as a sheet over the whole screen, tab bar included.
    await tabs.getByRole("tab", { name: "Tasks" }).click();
    await expect(page.getByRole("link", { name: "PR #51" })).toHaveAttribute(
        "href",
        "https://github.com/joshevensen/fibermade-app/pull/51",
    );
    await expect(page.getByText("Yarn weight filter")).toHaveCount(0);

    await page.getByRole("button", { name: "Open Task 37" }).click();

    const taskView = page
        .getByRole("region")
        .filter({
            has: page.getByRole("heading", {
                name: "Wholesale order form for shops",
            }),
        });

    await expect(
        taskView.getByText("Task 37 · fibermade-app · Review · Read-only"),
    ).toBeVisible();
    await expect(taskView.getByRole("heading", { name: "Goal" })).toBeVisible();
    expect(await taskView.boundingBox()).toMatchObject({
        x: 0,
        y: 0,
        width: screen.width,
        height: screen.height,
    });

    await taskView.getByRole("button", { name: "Close" }).click();
    await expect(taskView).toBeHidden();
    await expect(tabs.getByRole("tab", { name: "Tasks" })).toHaveAttribute(
        "aria-selected",
        "true",
    );

    // AC-12: Drafts lists drafts and ideas.
    await tabs.getByRole("tab", { name: "Drafts" }).click();
    await expect(
        page.getByRole("button", { name: "Open Task 40" }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", { name: "Open Task 41" }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", { name: "Open Task 37" }),
    ).toHaveCount(0);

    // AC-6 and AC-12: a kept file opens from Files as a full-screen sheet, with its keep switch as worded today.
    await tabs.getByRole("tab", { name: "Files" }).click();
    await page
        .getByRole("region", { name: "Kept", exact: true })
        .getByRole("button", { name: "Open launch-plan.md, kept" })
        .click();

    const viewer = page.getByRole("region", { name: "launch-plan.md" });

    await expect(
        viewer.getByRole("heading", { name: "Fibermade launch plan" }),
    ).toBeVisible();
    await expect(
        viewer.getByRole("switch", {
            name: "Kept. Donna finds it when it comes up",
        }),
    ).toBeChecked();
    expect(await viewer.boundingBox()).toMatchObject({
        x: 0,
        y: 0,
        width: screen.width,
        height: screen.height,
    });

    await viewer.getByRole("button", { name: "Close" }).click();
    await expect(viewer).toBeHidden();

    // AC-3: the tab is never remembered; a reload opens on Chat.
    await page.reload();

    await expect(
        page
            .getByRole("tablist", { name: "Donna" })
            .getByRole("tab", { name: "Chat" }),
    ).toHaveAttribute("aria-selected", "true");
    await expect(page.getByLabel("Message Donna")).toBeVisible();

    expect(donna.sends).toHaveLength(0);
});

test("on a Mac: the lists column beside the chat, its widths, a file opening inside it, and the page scrolling the messages under a pinned input", async ({
    page,
    donna,
}, testInfo) => {
    test.skip(
        testInfo.project.name !== "desktop",
        "The two columns are the wide layout.",
    );

    donna.seedRepos();
    donna.file("launch-plan.md", PLAN);

    for (let n = 1; n <= 40; n += 1) {
        donna.said(n % 2 ? "josh" : "donna", `Message ${n}`, daysAgo(1));
    }

    await page.setViewportSize({ width: 1280, height: 720 });
    await page.goto("/");

    // AC-4: the header and the list tabs are in the left column; the chat on the right has no header.
    const lists = page.getByRole("tablist", { name: "Lists" });

    await expect(lists.getByRole("tab")).toHaveText([
        "Projects",
        "Tasks",
        "Drafts",
        "Files",
    ]);
    await expect(page.getByLabel(COSTS_LABEL)).toBeVisible();
    await expect(page.getByRole("tablist", { name: "Donna" })).toBeHidden();
    await expect(page.locator(".chatcol .app-header")).toHaveCount(0);

    const side = await box(page, ".side");
    const chat = await box(page, ".chatcol");
    const header = await box(page, ".app-header");

    // AC-5: from 1200px the chat is 700px and the lists take the rest.
    expect(Math.abs(chat.width - 700)).toBeLessThanOrEqual(2);
    expect(Math.abs(side.width - 580)).toBeLessThanOrEqual(2);
    expect(side.x).toBeLessThanOrEqual(1);
    expect(side.x + side.width).toBeLessThanOrEqual(chat.x + 1);
    expect(header.x + header.width).toBeLessThanOrEqual(
        side.x + side.width + 1,
    );

    // AC-4: the composer shows whatever list is open.
    await lists.getByRole("tab", { name: "Projects" }).click();
    await expect(
        page.locator(".project-card", { hasText: "Fibermade" }),
    ).toContainText("3 tasks · 1 draft");
    await expect(page.getByLabel("Message Donna")).toBeVisible();

    // AC-6: a file opened from Files shows inside the lists column, under the header, and the chat keeps its width.
    await lists.getByRole("tab", { name: "Files" }).click();
    await page.getByRole("button", { name: "Open launch-plan.md" }).click();

    const viewer = page.getByRole("region", { name: "launch-plan.md" });

    await expect(
        viewer.getByRole("heading", { name: "Fibermade launch plan" }),
    ).toBeVisible();
    await expect(viewer.getByRole("button", { name: "Edit" })).toBeVisible();
    await expect(lists).toBeHidden();

    const file = (await viewer.boundingBox())!;

    expect(Math.abs(file.x - side.x)).toBeLessThanOrEqual(2);
    expect(Math.abs(file.width - side.width)).toBeLessThanOrEqual(2);
    expect(file.y).toBeGreaterThanOrEqual(header.y + header.height - 1);
    await expect(page.getByLabel(COSTS_LABEL)).toBeVisible();
    expect(
        Math.abs((await box(page, ".chatcol")).width - 700),
    ).toBeLessThanOrEqual(2);

    await viewer
        .getByRole("switch", { name: "Not kept. Only for this conversation" })
        .click();
    await expect(
        viewer.getByRole("switch", {
            name: "Kept. Donna finds it when it comes up",
        }),
    ).toBeChecked();

    await viewer.getByRole("button", { name: "Close" }).click();
    await expect(viewer).toBeHidden();
    await expect(lists).toBeVisible();

    // AC-13: the page scrolls the messages; the input stays pinned and never covers the last one; the lists column stays put.
    const input = page.getByLabel("Message Donna");

    await expect(
        page.getByText("Message 40", { exact: true }),
    ).toBeInViewport();
    expect(
        await page.evaluate(
            () => document.scrollingElement!.scrollHeight > window.innerHeight,
        ),
    ).toBe(true);

    const last = (await page
        .getByText("Message 40", { exact: true })
        .boundingBox())!;
    const pinned = (await input.boundingBox())!;

    expect(last.y + last.height).toBeLessThanOrEqual(pinned.y);

    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(
        page.getByText("Message 40", { exact: true }),
    ).not.toBeInViewport();
    await expect(input).toBeInViewport();
    expect(
        Math.abs((await input.boundingBox())!.y - pinned.y),
    ).toBeLessThanOrEqual(1);
    expect(Math.abs((await box(page, ".side")).y - side.y)).toBeLessThanOrEqual(
        1,
    );

    // A new message only pulls the page down when it was already at the bottom.
    const poll = () =>
        page.evaluate(() =>
            document.dispatchEvent(new Event("visibilitychange")),
        );

    donna.said("donna", "Sent from the phone.", new Date().toISOString());
    await poll();
    await expect(page.getByText("Sent from the phone.")).toBeAttached();
    await expect(page.getByText("Sent from the phone.")).not.toBeInViewport();

    await page.evaluate(() =>
        window.scrollTo(0, document.scrollingElement!.scrollHeight),
    );
    donna.said("donna", "And another.", new Date().toISOString());
    await poll();
    await expect(page.getByText("And another.")).toBeInViewport();

    // AC-5: under 1200px the two columns are equal.
    await page.setViewportSize({ width: 1000, height: 720 });

    await expect
        .poll(async () => Math.round((await box(page, ".side")).width))
        .toBe(500);
    expect(
        Math.abs((await box(page, ".chatcol")).width - 500),
    ).toBeLessThanOrEqual(2);

    // AC-14: a removed command is an ordinary message for Donna now.
    await input.fill("/projects");
    await page.getByRole("button", { name: "Send" }).click();

    await expect
        .poll(() => donna.sends.map((sent) => sent.body))
        .toEqual(["/projects"]);
});
