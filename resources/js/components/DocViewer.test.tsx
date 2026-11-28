import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { api } from '../api/client';
import type { DocumentDetail } from '../api/types';
import { DocViewer } from './DocViewer';

vi.mock('../api/client', async (original) => ({
    ...(await original<typeof import('../api/client')>()),
    api: { document: vi.fn() },
}));

function doc(overrides: Partial<DocumentDetail> = {}): DocumentDetail {
    return {
        id: 4,
        path: 'docs/vision.md',
        body: '# Donna\n\nOne place. One context pool.',
        skipped_reason: null,
        truncated: false,
        size_bytes: 38_000,
        url: 'https://github.com/joshevensen/donna/blob/main/docs/vision.md',
        updated_at: new Date().toISOString(),
        repository: { id: 3, name: 'donna' },
        ...overrides,
    };
}

function open(shown: DocumentDetail) {
    vi.mocked(api.document).mockResolvedValue(shown);

    render(<DocViewer id={shown.id} active back={null} timeZone="America/Chicago" onBack={vi.fn()} onClose={vi.fn()} />);
}

describe('a repo doc', () => {
    it('is rendered as written under its path, read-only, with the way to GitHub', async () => {
        open(doc());

        expect(await screen.findByRole('heading', { name: 'Donna', level: 1 })).toBeTruthy();
        expect(screen.getByRole('heading', { name: 'docs/vision.md' })).toBeTruthy();
        // The time is when Donna's copy last changed, not when the commit was made.
        expect(screen.getByText('donna · Read-only · synced just now')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Open on GitHub' }).getAttribute('href')).toBe('https://github.com/joshevensen/donna/blob/main/docs/vision.md');
    });

    it.each([
        ['too_large', /This doc is too large to show here\./],
        ['not_text', /This doc isn't text Donna can show\./],
    ])('says why a doc that is not stored (%s) can only be read on GitHub', async (reason, words) => {
        open(doc({ body: null, skipped_reason: reason }));

        expect(await screen.findByText(words)).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Read it on GitHub' }).getAttribute('href')).toBe('https://github.com/joshevensen/donna/blob/main/docs/vision.md');
    });
});
