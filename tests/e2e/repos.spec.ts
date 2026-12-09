import { daysAgo, expect, test } from './support/test';

/*
 | Josh's code, read in the app from what was synced: an issue or pull
 | request opened from what Donna cites, and a doc found with /doc. None of
 | it reaches Donna. (Projects, tasks and drafts are the lists: lists.spec.ts.)
 */

// Task 38: /repos is gone, and a repo opens no view of its own. What was synced from one still opens from where Donna cites it.
test('a source opens an issue to its body, comments and linked pull request, and the pull request goes Back to it', async ({ page, donna }) => {
    donna.seedRepos();
    donna.said('donna', 'The Shopify import has a pull request waiting.', daysAgo(0, '08:00'), {
        sources: [{ type: 'repo', label: "fibermade-app #42 Migrate a Shopify store's products and stock", open: { type: 'issue', id: 42 } }],
    });

    await page.goto('/');
    await page.getByText('The Shopify import has a pull request waiting.').click();
    await page.getByRole('button', { name: '1 source' }).click();
    await page.getByRole('dialog', { name: 'What Donna looked at' }).getByRole('button', { name: /fibermade-app #42/ }).click();

    const issue = page.getByRole('region', { name: /fibermade-app #42/ });

    await expect(issue.getByRole('heading', { name: "Migrate a Shopify store's products and stock", level: 1 })).toBeVisible();
    await expect(issue.getByText('A dyer moving from Shopify brings their products')).toBeVisible();

    // Orc's Decisions table reads as a table, and its markers never show.
    await expect(issue.getByRole('cell', { name: 'Queue the import' })).toBeVisible();
    await expect(issue.getByText('orc:issue')).toHaveCount(0);

    await expect(issue.getByText('Studio two goes first. Their export has 180 products.')).toBeVisible();
    await expect(issue.locator('.comment[data-orc="true"]')).toContainText('Opened #48. Standard tier.');
    await expect(issue.getByRole('button', { name: 'Open pull request 48' })).toContainText('Passing');

    // The pull request opens over the issue, and Back returns to it.
    await issue.getByRole('button', { name: 'Open pull request 48' }).click();
    await expect(page.getByRole('region', { name: /fibermade-app #48/ }).getByText('CI passing')).toBeVisible();

    await page.getByRole('button', { name: 'Back to fibermade-app #42' }).click();
    await expect(issue.getByRole('heading', { level: 1 })).toBeVisible();

    await issue.getByRole('button', { name: 'Close' }).click();
    await expect(issue).toBeHidden();

    expect(donna.sends).toHaveLength(0);
});

test('/doc with two matches asks which, and /doc alone says how to use it, all without Donna', async ({ page, donna }) => {
    donna.seedRepos();

    const ask = async (text: string) => {
        await page.getByLabel('Message Donna').fill(text);
        await page.getByRole('button', { name: 'Send' }).click();
    };

    await page.goto('/');

    // Both of Fibermade's repos have a docs/launch.md: the server's sentence, and a card for each.
    await ask('/doc fibermade launch');

    await expect(page.getByText('Two docs match. Which one?')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Open doc docs/launch.md in fibermade-app' })).toBeVisible();

    await page.getByRole('button', { name: 'Open doc docs/launch.md in fibermade-website' }).click();

    const doc = page.getByRole('region', { name: 'docs/launch.md' });

    await expect(doc.getByRole('heading', { name: 'Website launch', level: 1 })).toBeVisible();
    await doc.getByRole('button', { name: 'Close' }).click();

    await ask('/doc');
    await expect(page.getByText('Use it like this:')).toBeVisible();

    // Only the one that named something was looked up, and nothing went to Donna.
    expect(donna.lookups).toEqual([{ command: 'doc', repo: 'fibermade', q: 'launch' }]);
    expect(donna.sends).toHaveLength(0);
});
