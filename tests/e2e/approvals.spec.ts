import { daysAgo, expect, test } from './support/test';

/*
 | Approvals in the chat (docs/tech/phase-5.md): a card under her reply with
 | exactly what she will post, and nothing happens until the tap.
 */

test('approve a comment: the card shows the exact words, and the tap posts it', async ({ page, donna }) => {
    const waiting = donna.approval('Studio two goes first. Their export has 180 products.');
    donna.said('josh', 'Tell #42 that studio two goes first.', daysAgo(0, '09:00'));
    donna.said('donna', "Here's what I'd post on #42.", daysAgo(0, '09:00'), { approvals: [waiting] });

    await page.goto('/');

    const card = page.getByRole('region', { name: 'Comment on fibermade-app #42' });

    await expect(card.getByText('Studio two goes first. Their export has 180 products.')).toBeVisible();
    await expect(card.getByText("Migrate a Shopify store's products and stock")).toBeVisible();
    await expect(card.getByText(/Nothing is posted until you tap Approve/)).toBeVisible();

    await card.getByRole('button', { name: 'Approve' }).click();

    await expect(card.getByRole('status')).toHaveText('Posted · View on GitHub');
    await expect(card.getByRole('link', { name: 'View on GitHub' })).toHaveAttribute('href', 'https://github.com/joshevensen/fibermade-app/issues/42#issuecomment-99');
    await expect(card.getByRole('button')).toHaveCount(0);

    expect(donna.taps).toEqual([{ id: waiting.id, decision: 'approve' }]);
});

test('decline one card, then /decline the rest', async ({ page, donna }) => {
    const comment = donna.approval('Studio two goes first.');
    const issue = donna.approval('<!-- orc:idea -->\n## Goal\nCope with 180 products.', {
        type: 'github.issue.create',
        summary: 'New issue in fibermade-app: Import times out',
        subject: null,
        title: 'Import times out',
    });
    const label = donna.approval('', { type: 'github.label', summary: 'Add label ready to fibermade-app #42', text: null, labels: { add: ['ready'], remove: [] } });
    donna.said('josh', 'Comment on #42, file the timeout, and mark #42 ready.', daysAgo(0, '09:00'));
    donna.said('donna', 'Three things for you to approve. Each one is separate.', daysAgo(0, '09:00'), { approvals: [comment, issue, label] });

    await page.goto('/');

    const first = page.getByRole('region', { name: 'Comment on fibermade-app #42' });
    await first.getByRole('button', { name: 'Decline' }).click();
    await expect(first.getByRole('status')).toHaveText('Declined. Nothing was posted.');

    // The other two are still waiting, until /decline clears them at once.
    await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(2);

    await page.getByLabel('Message Donna').fill('/decline');
    await page.getByRole('button', { name: 'Send' }).click();

    await expect(page.getByText('Declined all 2 things that were waiting. Nothing was posted or changed.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(0);
    await expect(page.getByRole('region', { name: 'New issue in fibermade-app: Import times out' }).getByRole('status')).toHaveText('Declined. Nothing was created.');

    // /decline is the app's: nothing was sent to Donna.
    expect(donna.sends).toHaveLength(0);
});

test('ask for a different wording: the new draft replaces the old card, which can no longer be approved', async ({ page, donna }) => {
    const first = donna.approval('Studio two goes first. Their export has 180 products, so the import has to cope with that.');
    donna.said('josh', 'Tell #42 that studio two goes first.', daysAgo(0, '09:00'));
    donna.said('donna', "Here's what I'd post on #42.", daysAgo(0, '09:00'), { approvals: [first] });

    const second = donna.approval('Studio two goes first.', { supersedes_id: first.id });
    donna.replies.push({ bubbles: ["Done. This one replaces the first, which can't be approved any more."], approvals: [second] });

    await page.goto('/');

    await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(1);

    await page.getByLabel('Message Donna').fill('Shorter. Leave out the export.');
    await page.getByRole('button', { name: 'Send' }).click();

    await expect(page.getByText("Done. This one replaces the first, which can't be approved any more.")).toBeVisible();

    // The new draft is the one waiting, and the old card says what became of it.
    const cards = page.getByRole('region', { name: 'Comment on fibermade-app #42' });
    await expect(cards.last().getByText('Studio two goes first.', { exact: true })).toBeVisible();
    await expect(cards.last().getByRole('button', { name: 'Approve' })).toBeVisible();
    await expect(cards.first().getByRole('status')).toHaveText('Replaced by a newer draft');
    await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(1);
});
