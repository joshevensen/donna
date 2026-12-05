import { expect, test } from './support/test';

/*
 | Josh's code projects, read in the app: /repos, /tasks and /projects answer
 | from what was synced, in the viewer or as cards. None of it reaches Donna.
 */

test('/repos lists the repos by project, and a repo opens to its issues, an issue to its body, comments and linked pull request', async ({ page, donna }) => {
    donna.seedRepos();

    await page.goto('/');
    await page.getByLabel('Message Donna').fill('/repos');
    await page.getByRole('button', { name: 'Send' }).click();

    await expect(page.getByRole('region', { name: 'Fibermade' }).getByRole('button', { name: 'Open repo fibermade-website' })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Not in a project' }).getByRole('button', { name: 'Open repo ptrnformat/pattern-parser' })).toBeVisible();

    await page.getByRole('button', { name: 'Open repo fibermade-app' }).click();

    const repo = page.getByRole('region', { name: 'fibermade-app', exact: true });

    // Issues is the tab it opens on, grouped by milestone, each issue with its pull request.
    await expect(repo.getByRole('tab', { name: 'Issues 4' })).toHaveAttribute('aria-selected', 'true');
    await expect(repo.getByRole('region', { name: 'Launch' }).getByText(/Launch · due Jan 25, \d{4} · 3 open/)).toBeVisible();
    await expect(repo.getByRole('region', { name: 'No milestone' }).getByText('Yarn weight filter is case-sensitive')).toBeVisible();
    await expect(repo.getByRole('button', { name: /Open issue 44/ }).getByText('PR #51')).toBeVisible();

    await repo.getByRole('button', { name: /Open issue 42/ }).click();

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

    await page.getByRole('button', { name: 'Back to fibermade-app', exact: true }).click();
    await expect(repo.getByRole('tab', { name: 'Issues 4' })).toBeVisible();

    expect(donna.sends).toHaveLength(0);
});

test('/tasks lists what is in flight by repo and status with a PR link, /drafts lists the rest, and neither reaches Donna', async ({ page, donna }) => {
    const task = (id: number, title: string, status: string, pull_request: { number: number; url: string } | null) => ({ id, label: `Task ${id}`, title, status, repository: { id: 1, name: 'donna' }, pull_request });

    donna.codeTasks = [
        task(6, 'Tasks command', 'review', { number: 25, url: 'https://github.com/joshevensen/donna/pull/25' }),
        task(7, 'Queue view', 'ready', null),
        task(8, 'An idea', 'idea', null),
        task(9, 'Shipped', 'done', null),
    ];

    await page.goto('/');
    await page.getByLabel('Message Donna').fill('/tasks');
    await page.getByRole('button', { name: 'Send' }).click();

    await expect(page.getByRole('link', { name: 'PR #25' })).toHaveAttribute('href', 'https://github.com/joshevensen/donna/pull/25');
    await expect(page.getByText('Queue view')).toBeVisible();
    await expect(page.getByText('An idea')).toHaveCount(0);

    await page.getByLabel('Message Donna').fill('/drafts');
    await page.getByRole('button', { name: 'Send' }).click();

    await expect(page.getByText('An idea')).toBeVisible();

    expect(donna.sends).toHaveLength(0);
});

test('/tasks and /drafts say so when there is nothing to list', async ({ page, donna }) => {
    donna.codeTasks = [];

    await page.goto('/');
    await page.getByLabel('Message Donna').fill('/tasks');
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByText('Nothing in flight.')).toBeVisible();

    await page.getByLabel('Message Donna').fill('/drafts');
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.getByText('No drafts or ideas.')).toBeVisible();
});

test('/projects shows a line per project: its open issues, and each open pull request with its CI in words', async ({ page, donna }) => {
    donna.seedRepos();

    await page.goto('/');
    await page.getByLabel('Message Donna').fill('/projects');
    await page.getByRole('button', { name: 'Send' }).click();

    const fibermade = page.getByRole('button', { name: 'Open project Fibermade' });

    await expect(fibermade).toContainText('Main · fibermade-app, fibermade-website');
    await expect(fibermade).toContainText('4 open issues, 2 with a PR');
    await expect(fibermade.getByText('#48 Passing')).toBeVisible();
    await expect(fibermade.getByText('#51 Failing')).toBeVisible();

    await expect(page.getByRole('button', { name: 'Open project Donna' })).toContainText('No open issues · no open PRs');
    await expect(page.getByText("1 repo isn't in a project.")).toBeVisible();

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
