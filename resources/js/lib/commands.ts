/*
 | Slash commands are handled here, in the app. They never reach Donna and
 | cost nothing. Anything else that starts with "/" is an ordinary message.
 */

export type CommandName = 'cost' | 'decline' | 'doc' | 'drafts' | 'eval' | 'files' | 'models' | 'people' | 'projects' | 'repos' | 'settings' | 'tasks';

export interface CommandInfo {
    name: CommandName;
    /** What's typed: "/cost". */
    text: string;
    /** What goes after it, as a hint: "repo number". Only the commands that take arguments have one. */
    args?: string;
    description: string;
    /** How to use it, shown when the arguments are missing or don't fit. */
    usage?: string;
}

/** A command as typed. `args` is empty when the command takes none, or when what was typed after it doesn't fit. */
export interface ParsedCommand {
    name: CommandName;
    args: string[];
}

/** Every command, alphabetical, as the command list shows them. */
export const COMMANDS: CommandInfo[] = [
    { name: 'cost', text: '/cost', description: "What I've cost today and this month" },
    { name: 'decline', text: '/decline', description: 'Decline everything waiting for your approval' },
    { name: 'doc', text: '/doc', args: 'repo doc', description: 'A doc from a repo, as written', usage: 'Use it like this: `/doc donna vision`' },
    { name: 'drafts', text: '/drafts', description: 'Tasks still being written, and ideas' },
    { name: 'eval', text: '/eval', description: 'Review my work for the eval set, or leave' },
    { name: 'files', text: '/files', description: 'Your files, kept ones first' },
    { name: 'models', text: '/models', description: 'The models I use, their prices and scores' },
    { name: 'people', text: '/people', description: 'The people I know about' },
    { name: 'projects', text: '/projects', description: 'Your projects and where they stand' },
    { name: 'repos', text: '/repos', description: 'Your repos, by project' },
    { name: 'settings', text: '/settings', description: 'Notifications and signing out' },
    { name: 'tasks', text: '/tasks', description: "What's in flight, by repo" },
];

/** What comes after `/doc`: the repo or project, then everything else as the doc's path or name. */
function docArgs(words: string[]): string[] {
    return words.length < 2 ? [] : [words[0]!, words.slice(1).join(' ')];
}

/**
 * The command the text is, or null when it is a message for Donna.
 *
 * A command that takes no arguments has to be typed exactly, ignoring case
 * and extra spaces. `/doc` is a command whenever the text starts with it, whatever
 * follows: what follows is never sent anywhere but the lookup, and when it doesn't fit the answer is how to use the command.
 */
export function parseCommand(text: string): ParsedCommand | null {
    const [typed = '', ...words] = text.trim().split(/\s+/);
    const command = COMMANDS.find((candidate) => candidate.text === typed.toLowerCase());

    if (command === undefined) {
        return null;
    }

    if (command.args === undefined) {
        return words.length === 0 ? { name: command.name, args: [] } : null;
    }

    return { name: command.name, args: docArgs(words) };
}

/** What picking a command puts in the field: one that takes arguments is left ready for them. */
export function commandDraft(command: CommandInfo): string {
    return command.args === undefined ? command.text : `${command.text} `;
}
