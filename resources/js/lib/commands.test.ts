import { describe, expect, it } from "vitest";
import { COMMANDS, parseCommand } from "./commands";

describe("COMMANDS", () => {
    it("is alphabetical, and each command is typed as a slash and its name", () => {
        const texts = COMMANDS.map((command) => command.text);

        expect(texts).toEqual([...texts].sort());
        expect(
            COMMANDS.every(
                (command) =>
                    command.text === `/${command.name}` &&
                    command.description !== "",
            ),
        ).toBe(true);
    });

    // Task 38, AC-14: the lists moved out of the chat, so their commands and picker entries are gone.
    it("holds only the commands that stay once the lists have their own place", () => {
        expect(COMMANDS.map((command) => command.text)).toEqual([
            "/cost",
            "/decline",
            "/doc",
            "/eval",
            "/people",
            "/settings",
        ]);
    });
});

describe("parseCommand", () => {
    it.each([
        ["/cost", "cost"],
        ["/decline", "decline"],
        ["/eval", "eval"],
        ["/people", "people"],
        ["/settings", "settings"],
        ["/PEOPLE", "people"],
        ["  /COST  ", "cost"],
        ["/Decline\n", "decline"],
        ["\t/SeTTings ", "settings"],
    ])("handles %j on the device", (text, name) => {
        expect(parseCommand(text)).toEqual({ name, args: [] });
    });

    // `/doc {repo} {path or name}`: the arguments go to the lookup, never to Donna.
    it.each([
        ["/doc donna vision", "doc", ["donna", "vision"]],
        [
            "/doc donna docs/tech/phase-4.md",
            "doc",
            ["donna", "docs/tech/phase-4.md"],
        ],
        [
            "/Doc fibermade launch checklist",
            "doc",
            ["fibermade", "launch checklist"],
        ],
    ])("reads the arguments of %j", (text, name, args) => {
        expect(parseCommand(text)).toEqual({ name, args });
    });

    // Still a command, so it is answered on the device with how to use it.
    it.each(["/doc", "/doc donna"])(
        "keeps %j as a command with no arguments when they are missing or do not fit",
        (text) => {
            expect(parseCommand(text)?.args).toEqual([]);
        },
    );

    // Anything else is a message for Donna, including the commands that were removed and paths.
    it.each([
        "/help",
        "/signout",
        "/signout all",
        "/notifications",
        "/",
        "/cost please",
        "/repos now",
        "/files/launch-plan.md",
        "/etc/hosts is wrong",
        "/issues are piling up",
        "/issue donna 42",
        "/tasks now",
        "/docs/vision.md",
        "what is /cost",
        "cost",
        // Task 38, AC-14: the five commands the lists replaced are ordinary messages for Donna now.
        "/projects",
        "/repos",
        "/tasks",
        "/drafts",
        "/files",
        "/Projects\n",
        "/DRAFTS",
    ])("sends %j as an ordinary message", (text) => {
        expect(parseCommand(text)).toBeNull();
    });
});
