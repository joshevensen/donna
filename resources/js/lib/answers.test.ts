import { describe, expect, it } from 'vitest';
import type { CostSummary, ModelCapabilitySummary, ModelCatalog, PersonSummary } from '../api/types';
import { formatCosts, formatModels, formatPeople } from './answers';

describe('formatPeople', () => {
    // Names can come from extraction; one holding markdown stays text in her bubble.
    it('shows names exactly as they are, never as links or formatting', () => {
        expect(formatPeople([{ id: 1, name: '[Sam](https://example.com)', relationship: '*friend*' }])).toBe(
            '- \\[Sam\\]\\(https://example.com\\) — \\*friend\\*',
        );
    });

    it('says so when Donna knows no one', () => {
        expect(formatPeople([])).toBe("I don't know anyone yet.");
    });

    it('lists each person with their relationship, or just the name when it is unknown', () => {
        const people: PersonSummary[] = [
            { id: 3, name: 'Kristen', relationship: 'wife' },
            { id: 4, name: 'Sam', relationship: null },
            { id: 5, name: 'Tom', relationship: 'brother' },
        ];

        expect(formatPeople(people)).toBe('- Kristen — wife\n- Sam\n- Tom — brother');
    });
});

describe('formatCosts', () => {
    const nothing = { total_usd: '0.00', calls: 0, by_purpose: {}, code_runs: 0, code_run_minutes: 0 };

    it('says "Nothing yet." for a period with no calls', () => {
        const costs: CostSummary = {
            today: nothing,
            this_month: { total_usd: '0.42', calls: 18, by_purpose: { embedding: { usd: '0.01', calls: 3 }, reply: { usd: '0.41', calls: 15 } }, code_runs: 0, code_run_minutes: 0 },
            projected_usd: '1.30',
        };

        expect(formatCosts(costs)).toBe('**Today** — Nothing yet.\n\n**This month** — $0.42 · 18 calls\n\n- Embedding $0.01 · 3\n- Reply $0.41 · 15');
    });

    it('says "1 call", not "1 calls"', () => {
        const once = { total_usd: '0.01', calls: 1, by_purpose: { tagging: { usd: '0.01', calls: 1 } }, code_runs: 0, code_run_minutes: 0 };

        expect(formatCosts({ today: once, this_month: once, projected_usd: '0.31' })).toBe(
            '**Today** — $0.01 · 1 call\n\n- Tagging $0.01 · 1\n\n**This month** — $0.01 · 1 call\n\n- Tagging $0.01 · 1',
        );
    });

    // phase-6.md, Cost: a code run is runs and minutes, never $0 spent.
    it('counts code runs in runs and minutes, not dollars', () => {
        const runs = { total_usd: '0.00', calls: 0, by_purpose: {}, code_runs: 2, code_run_minutes: 47 };

        expect(formatCosts({ today: nothing, this_month: runs, projected_usd: '0.00' })).toBe('**Today** — Nothing yet.\n\n**This month** — $0.00 · 0 calls\n\n- Code runs · 2 runs · 47 min');
    });
});

// phase-6.3.md, story 5: each model with its status and price, and per capability its latest score and whether it is in use.
describe('formatModels', () => {
    const none: ModelCapabilitySummary = { fit: null, score: null, cost_per_case_usd: null, scored_on: null, in_use: false };

    it('shows what each capability uses, then each model with its price and places', () => {
        const catalog: ModelCatalog = {
            settings: [
                { capability: 'reply', model_id: 'claude-sonnet-5-5', display_name: 'Claude Sonnet 5.5', margin: 0.05, floor: 0.5 },
                { capability: 'tagging', model_id: 'claude-haiku-5-5', display_name: 'Claude Haiku 5.5', margin: 0.03, floor: 0.6 },
            ],
            models: [
                {
                    model_id: 'claude-haiku-5-5',
                    display_name: 'Claude Haiku 5.5',
                    status: 'active',
                    retires_on: null,
                    price: { input: '0.100000', output: '0.500000', cache_write: '0.125000', cache_write_1h: '0.200000', cache_read: '0.010000' },
                    capabilities: {
                        reply: { ...none, fit: 'rejected' },
                        tagging: { fit: 'approved', score: 0.93, cost_per_case_usd: '0.001200', scored_on: '2026-12-03', in_use: true },
                        extraction: { ...none, fit: 'approved' },
                    },
                },
                {
                    model_id: 'claude-haiku-6',
                    display_name: '[Haiku 6](https://example.com)',
                    status: 'deprecated',
                    retires_on: '2027-03-01',
                    price: null,
                    capabilities: { reply: none, tagging: { ...none, fit: 'proposed' }, extraction: none },
                },
            ],
        };

        expect(formatModels(catalog)).toBe(
            [
                '**In use**',
                '',
                '- Reply: Claude Sonnet 5.5 · margin 0.05 · floor 0.50',
                '- Tagging: Claude Haiku 5.5 · margin 0.03 · floor 0.60',
                '',
                '**Models**',
                '',
                '- **Claude Haiku 5.5** · active · $0.10 in, $0.50 out per million · reply rejected · tagging 0.93 on Dec 3, $0.0012 a case, in use · extraction not scored',
                '- **\\[Haiku 6\\]\\(https://example.com\\)** · deprecated, retires Mar 1, 2027 · no price yet · tagging proposed',
            ].join('\n'),
        );
    });
});
