import { describe, expect, it } from 'vitest';
import { COMMANDS, parseCommand } from './commands';

describe('COMMANDS', () => {
    it('is alphabetical, and each command is typed as a slash and its name', () => {
        const texts = COMMANDS.map((command) => command.text);

        expect(texts).toEqual([...texts].sort());
        expect(COMMANDS.every((command) => command.text === `/${command.name}` && command.description !== '')).toBe(true);
    });
});

describe('parseCommand', () => {
    it.each([
        ['/cost', 'cost'],
        ['/decline', 'decline'],
        ['/files', 'files'],
        ['/people', 'people'],
        ['/projects', 'projects'],
        ['/repos', 'repos'],
        ['/settings', 'settings'],
        ['  /COST  ', 'cost'],
        ['/Projects\n', 'projects'],
        ['\t/SeTTings ', 'settings'],
    ])('handles %j on the device', (text, name) => {
        expect(parseCommand(text)).toEqual({ name, args: [] });
    });

    // `/issue {repo} {number}` and `/doc {repo} {path or name}`: the arguments go to the lookup, never to Donna.
    it.each([
        ['/issue fibermade 42', 'issue', ['fibermade', '42']],
        ['/issue fibermade #42', 'issue', ['fibermade', '42']],
        ['  /ISSUE  ptrnformat/pattern-parser   7 ', 'issue', ['ptrnformat/pattern-parser', '7']],
        ['/issue Kitchen remodel 3', 'issue', ['Kitchen remodel', '3']],
        ['/doc donna vision', 'doc', ['donna', 'vision']],
        ['/doc donna docs/tech/phase-4.md', 'doc', ['donna', 'docs/tech/phase-4.md']],
        ['/Doc fibermade launch checklist', 'doc', ['fibermade', 'launch checklist']],
    ])('reads the arguments of %j', (text, name, args) => {
        expect(parseCommand(text)).toEqual({ name, args });
    });

    // Still a command, so it is answered on the device with how to use it.
    it.each(['/issue', '/issue 42', '/issue fibermade', '/issue fibermade forty-two', '/issue fibermade 42 please', '/issue fibermade 0', '/issue fibermade #0', '/doc', '/doc donna'])(
        'keeps %j as a command with no arguments when they are missing or do not fit',
        (text) => {
            expect(parseCommand(text)?.args).toEqual([]);
        },
    );

    // Anything else is a message for Donna, including the commands that were removed and paths.
    it.each([
        '/help',
        '/signout',
        '/signout all',
        '/notifications',
        '/',
        '/cost please',
        '/repos now',
        '/files/launch-plan.md',
        '/etc/hosts is wrong',
        '/issues are piling up',
        '/docs/vision.md',
        'what is /cost',
        'cost',
    ])('sends %j as an ordinary message', (text) => {
        expect(parseCommand(text)).toBeNull();
    });
});
