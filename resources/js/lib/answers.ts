/*
 | The answers to /people, /cost and /models, written as markdown for a local
 | note. They come straight from the API: no model call, no cost. (/projects
 | and /repos answer as cards; their wording is in repos.ts.)
 */

import type { CapabilityName, CostPeriodReport, CostSummary, ModelCapabilitySummary, ModelCatalog, ModelSummary, PersonSummary } from '../api/types';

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

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** A day as the server gives it ("2027-03-01"), already on Josh's clock: "Mar 1", with the year when asked. */
function day(text: string, withYear = false): string {
    const [year, month, date] = text.split('-').map(Number);

    return `${MONTHS[(month ?? 1) - 1]} ${date}${withYear ? `, ${year}` : ''}`;
}

/** Dollars or a score without trailing zeros past two places: "0.10", "0.0012", "3.00". */
function amount(value: string | number): string {
    const number = Number(value);
    const trimmed = number.toFixed(6).replace(/0+$/, '');

    return (trimmed.split('.')[1]?.length ?? 0) < 2 ? number.toFixed(2) : trimmed;
}

/** Where a model stands for one capability, or null where it was never proposed. */
function place(capability: CapabilityName, row: ModelCapabilitySummary): string | null {
    const inUse = row.in_use ? ', in use' : '';

    if (row.fit === null) {
        return row.in_use ? `${capability} in use` : null;
    }

    if (row.fit !== 'approved') {
        return `${capability} ${row.fit}`;
    }

    if (row.score === null) {
        return `${capability} not scored${inUse}`;
    }

    const when = row.scored_on === null ? '' : ` on ${day(row.scored_on)}`;
    const cost = row.cost_per_case_usd === null ? '' : `, $${amount(row.cost_per_case_usd)} a case`;

    return `${capability} ${amount(row.score)}${when}${cost}${inUse}`;
}

function modelLine(model: ModelSummary): string {
    const status = model.retires_on === null ? model.status : `${model.status}, retires ${day(model.retires_on, true)}`;
    const price = model.price === null ? 'no price yet' : `$${amount(model.price.input)} in, $${amount(model.price.output)} out per million`;
    const places = (Object.entries(model.capabilities) as [CapabilityName, ModelCapabilitySummary][])
        .map(([capability, row]) => place(capability, row))
        .filter((text): text is string => text !== null);

    // The display name comes from Anthropic's API: shown as text, never as markdown.
    return [`- **${plain(model.display_name)}** · ${status} · ${price}`, ...places].join(' · ');
}

export function formatModels(catalog: ModelCatalog): string {
    const settings = catalog.settings.map(
        (setting) =>
            `- ${setting.capability.charAt(0).toUpperCase()}${setting.capability.slice(1)}: ${plain(setting.display_name)} · margin ${amount(setting.margin)} · floor ${amount(setting.floor)}`,
    );

    return `**In use**\n\n${settings.join('\n')}\n\n**Models**\n\n${catalog.models.map(modelLine).join('\n')}`;
}
