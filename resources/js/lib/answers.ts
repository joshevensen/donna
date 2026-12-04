/*
 | The answers to /people and /cost, written as markdown for a local note.
 | They come straight from the API: no model call, no cost. (/projects and
 | /repos answer as cards; their wording is in repos.ts.)
 */

import type { CostPeriodReport, CostSummary, PersonSummary } from '../api/types';

export const ANSWER_FAILED = "I couldn't get that. Check your connection and try again.";

/**
 * A name as plain text. Names and relationships can come from extraction, so
 * one holding markdown must not turn into a link or formatting in her bubble.
 */
function plain(text: string): string {
    return text.replace(/[\\`*_[\]()<>#!|~]/g, '\\$&');
}

export function formatPeople(people: PersonSummary[]): string {
    if (people.length === 0) {
        return "I don't know anyone yet.";
    }

    return people.map((person) => (person.relationship !== null ? `- ${plain(person.name)} — ${plain(person.relationship)}` : `- ${plain(person.name)}`)).join('\n');
}

export function formatCosts(costs: CostSummary): string {
    return [costSection('Today', costs.today), costSection('This month', costs.this_month)].join('\n\n');
}

function costSection(title: string, report: CostPeriodReport): string {
    if (report.calls === 0 && report.code_runs === 0) {
        return `**${title}** — Nothing yet.`;
    }

    const heading = `**${title}** — $${report.total_usd} · ${report.calls} ${report.calls === 1 ? 'call' : 'calls'}`;
    const purposes = Object.entries(report.by_purpose).map(
        ([purpose, { usd, calls }]) => `- ${purpose.charAt(0).toUpperCase()}${purpose.slice(1)} $${usd} · ${calls}`,
    );

    // Code runs are on the Claude subscription: counted in runs and minutes, never as dollars.
    if (report.code_runs > 0) {
        purposes.push(`- Code runs · ${report.code_runs} ${report.code_runs === 1 ? 'run' : 'runs'} · ${report.code_run_minutes} min`);
    }

    return `${heading}\n\n${purposes.join('\n')}`;
}
