import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { SourcesSheet } from './SourcesSheet';

describe('what Donna looked at', () => {
    // A part of an issue or a doc she was given is read here, in the viewer, not on GitHub.
    it('opens a repo source and a file source in the viewer, and leaves a web source as a link', async () => {
        const user = userEvent.setup();
        const onOpen = vi.fn();

        render(
            <SourcesSheet
                sources={[
                    { type: 'repo', label: 'fibermade-app #42 › Acceptance criteria', url: 'https://github.com/joshevensen/fibermade-app/issues/42', open: { type: 'issue', id: 42 } },
                    { type: 'file', label: 'launch-plan.md › Pricing', file_id: 7 },
                    { type: 'web', label: 'Shipping', url: 'https://example.com/ship' },
                ]}
                onClose={vi.fn()}
                onOpen={onOpen}
            />,
        );

        expect(screen.getByText('Repo')).toBeTruthy();
        expect(screen.getAllByRole('link').map((link) => link.textContent)).toEqual(['Shipping']);

        await user.click(screen.getByRole('button', { name: 'fibermade-app #42 › Acceptance criteria' }));
        await user.click(screen.getByRole('button', { name: 'launch-plan.md › Pricing' }));

        expect(onOpen.mock.calls).toEqual([[{ kind: 'issue', id: 42 }], [{ kind: 'file', id: 7 }]]);
    });
});
