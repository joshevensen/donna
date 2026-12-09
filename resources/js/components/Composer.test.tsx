import { act, render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { api, ApiError, UploadCancelled } from "../api/client";
import type { FileItem } from "../api/types";
import { storage } from "../lib/storage";
import { Composer } from "./Composer";

vi.mock("../api/client", async (original) => ({
    ...(await original<typeof import("../api/client")>()),
    api: { uploadFile: vi.fn() },
}));

/** Stand in for the next upload: the test decides how far it gets and how it ends. */
function nextUpload() {
    const upload = {
        progress: (_fraction: number) => {},
        finish: (_file: FileItem) => {},
        fail: (_error: unknown) => {},
        cancel: vi.fn(),
    };

    vi.mocked(api.uploadFile).mockImplementationOnce((_file, onProgress) => {
        const done = new Promise<FileItem>((resolve, reject) => {
            upload.finish = resolve;
            upload.fail = reject;
        });

        upload.progress = onProgress;
        upload.cancel.mockImplementation(() =>
            upload.fail(new UploadCancelled()),
        );

        return { done, cancel: upload.cancel };
    });

    return upload;
}

function uploadedFile(overrides: Partial<FileItem> = {}): FileItem {
    return {
        id: 7,
        name: "launch-plan.md",
        kind: "markdown",
        mime: "text/markdown",
        size_bytes: 3072,
        kept: false,
        deleted: false,
        extraction: "ready",
        extraction_error: null,
        meta: { lines: 42 },
        version: 1,
        last_author: "josh",
        editable: true,
        created_at: "2026-11-27T20:14:00Z",
        updated_at: "2026-11-27T20:14:00Z",
        ...overrides,
    };
}

const picker = (container: HTMLElement, which: "file" | "photo") =>
    container.querySelector<HTMLInputElement>(`[data-picker="${which}"]`)!;

function onAPhone() {
    window.matchMedia = ((query: string) => ({
        matches: query === "(pointer: coarse)",
        media: query,
    })) as unknown as typeof window.matchMedia;
}

describe("Composer", () => {
    it("cannot send while the field is empty or only spaces", async () => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        expect(screen.getByRole("button", { name: "Send" })).toHaveProperty(
            "disabled",
            true,
        );

        await user.type(screen.getByLabelText("Message Donna"), "   {Enter}");

        expect(screen.getByRole("button", { name: "Send" })).toHaveProperty(
            "disabled",
            true,
        );
        expect(onSend).not.toHaveBeenCalled();
    });

    it("makes Enter a new line everywhere, and Ctrl+Enter, Cmd+Enter or Shift+Enter send", async () => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );
        const field = screen.getByLabelText("Message Donna");

        await user.type(field, "First line{Enter}second line");

        expect(onSend).not.toHaveBeenCalled();

        await user.keyboard("{Control>}{Enter}{/Control}");

        expect(onSend).toHaveBeenLastCalledWith("First line\nsecond line", []);
        expect(field).toHaveProperty("value", "");

        await user.type(field, "Again{Meta>}{Enter}{/Meta}");

        expect(onSend).toHaveBeenLastCalledWith("Again", []);

        await user.type(field, "Once more{Shift>}{Enter}{/Shift}");

        expect(onSend).toHaveBeenLastCalledWith("Once more", []);
    });

    it("carries a list on with Enter and ends it on an empty item", async () => {
        const user = userEvent.setup();
        render(
            <Composer
                onSend={() => {}}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );
        const field = screen.getByLabelText("Message Donna");

        await user.type(field, "1. one{Enter}two{Enter}{Enter}after");

        expect(field).toHaveProperty("value", "1. one\n2. two\nafter");
    });

    it("indents a list item with Tab, and outdents it with Shift+Tab", async () => {
        const user = userEvent.setup();
        render(
            <Composer
                onSend={() => {}}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );
        const field = screen.getByLabelText("Message Donna");

        await user.type(field, "- one{Enter}two{Tab}");

        expect(field).toHaveProperty("value", "- one\n  - two");

        await user.keyboard("{Shift>}{Tab}{/Shift}");

        expect(field).toHaveProperty("value", "- one\n- two");
    });

    it("makes Enter a new line on a phone, where the button sends", async () => {
        onAPhone();
        const user = userEvent.setup();
        const onSend = vi.fn();
        render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.type(
            screen.getByLabelText("Message Donna"),
            "One{Enter}two",
        );

        expect(onSend).not.toHaveBeenCalled();

        await user.click(screen.getByRole("button", { name: "Send" }));

        expect(onSend).toHaveBeenCalledExactlyOnceWith("One\ntwo", []);
    });

    it("keeps the draft across the app being closed, and clears it once sent", async () => {
        const user = userEvent.setup();
        const first = render(
            <Composer
                onSend={() => {}}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.type(
            screen.getByLabelText("Message Donna"),
            "Half a thought",
        );
        first.unmount();

        render(
            <Composer
                onSend={() => {}}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        expect(screen.getByLabelText("Message Donna")).toHaveProperty(
            "value",
            "Half a thought",
        );

        await user.type(
            screen.getByLabelText("Message Donna"),
            "{Control>}{Enter}{/Control}",
        );

        expect(storage.draft()).toBe("");
    });

    it("is a slim bar until it is focused or holds text, without swapping the field for another", async () => {
        const user = userEvent.setup();
        const { container } = render(
            <Composer
                onSend={() => {}}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );
        const field = screen.getByLabelText("Message Donna");

        expect(
            container
                .querySelector(".composer__field")
                ?.getAttribute("data-open"),
        ).toBe("false");

        await user.click(field);

        expect(
            container
                .querySelector(".composer__field")
                ?.getAttribute("data-open"),
        ).toBe("true");
        expect(screen.getByLabelText("Message Donna")).toBe(field);
    });

    // Task 38, AC-9: what Donna has cost moved to the header; nothing is drawn under the input, whatever it is handed.
    it("has no cost line under the input", () => {
        const stale = {
            costs: { today: "0.42", cycle: "12.30", projected: "42.37" },
        } as object;
        const { container } = render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
                {...stale}
            />,
        );

        expect(screen.queryByText(/\$0\.42|\$12\.30|Cycle/)).toBeNull();
        expect(container.querySelector(".composer__costs")).toBeNull();
    });

    it("opens a sheet from the plus to choose a file or a photo, and asks iOS for photos it can read", async () => {
        const user = userEvent.setup();
        const { container } = render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.click(screen.getByRole("button", { name: "Attach a file" }));

        const sheet = screen.getByRole("dialog", { name: "Attach" });

        expect(
            within(sheet).getByRole("button", { name: /Choose a file/ }),
        ).toBeTruthy();
        expect(
            within(sheet).getByRole("button", { name: "Choose a photo" }),
        ).toBeTruthy();

        await user.click(within(sheet).getByRole("button", { name: "Cancel" }));

        expect(screen.queryByRole("dialog", { name: "Attach" })).toBeNull();

        // Asking for these types is what makes an iPhone hand over a JPEG instead of HEIC. Files are not narrowed at all.
        expect(picker(container, "photo").accept).toBe(
            "image/jpeg,image/png,image/webp,image/gif",
        );
        expect(picker(container, "file").accept).toBe("");
    });

    it("uploads a picked file as a chip, holds send until it is ready, and sends it with no text at all", async () => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        const upload = nextUpload();
        const { container } = render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.upload(
            picker(container, "file"),
            new File(["# Plan"], "launch-plan.md", { type: "text/markdown" }),
        );

        const chips = screen.getByRole("list", { name: "Attachments" });

        expect(within(chips).getByText("launch-plan.md")).toBeTruthy();
        expect(screen.getByRole("button", { name: "Send" })).toHaveProperty(
            "disabled",
            true,
        );
        expect(screen.getByRole("status").textContent).toBe(
            "Send waits until the upload finishes.",
        );

        act(() => upload.progress(0.5));

        expect(within(chips).getByText(/Uploading… 50%/)).toBeTruthy();

        await act(async () => upload.finish(uploadedFile()));

        expect(within(chips).getByText("3 KB")).toBeTruthy();
        expect(screen.queryByRole("status")).toBeNull();

        await user.click(screen.getByRole("button", { name: "Send" }));

        expect(onSend).toHaveBeenCalledExactlyOnceWith("", [
            {
                id: 7,
                name: "launch-plan.md",
                kind: "markdown",
                size_bytes: 3072,
                meta: { lines: 42 },
            },
        ]);
        expect(screen.queryByRole("list", { name: "Attachments" })).toBeNull();
    });

    it("says why a file was refused, and will not send until it is removed", async () => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        const upload = nextUpload();
        const { container } = render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.type(
            screen.getByLabelText("Message Donna"),
            "Here is the price list",
        );
        await user.upload(
            picker(container, "file"),
            new File(["PK"], "price-list.xlsx"),
        );
        await act(async () =>
            upload.fail(
                new ApiError(422, "Refused", {
                    file: ["Unsupported. Text, PDF and images only"],
                }),
            ),
        );

        expect(
            screen.getByText("Unsupported. Text, PDF and images only"),
        ).toBeTruthy();
        expect(screen.getByRole("button", { name: "Send" })).toHaveProperty(
            "disabled",
            true,
        );
        expect(screen.getByRole("status").textContent).toBe(
            "Send waits until the refused file is removed.",
        );

        await user.click(
            screen.getByRole("button", { name: "Remove price-list.xlsx" }),
        );
        await user.click(screen.getByRole("button", { name: "Send" }));

        expect(onSend).toHaveBeenCalledExactlyOnceWith(
            "Here is the price list",
            [],
        );
    });

    it("stops an upload when its chip is removed", async () => {
        const user = userEvent.setup();
        const upload = nextUpload();
        const { container } = render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.upload(
            picker(container, "file"),
            new File(["a,b"], "stripe-payouts-nov.csv"),
        );
        await user.click(
            screen.getByRole("button", {
                name: "Cancel upload of stripe-payouts-nov.csv",
            }),
        );

        expect(upload.cancel).toHaveBeenCalledOnce();
        expect(screen.queryByRole("list", { name: "Attachments" })).toBeNull();
    });

    it("takes five files at most and says the rest were left out", async () => {
        const user = userEvent.setup();
        const { container } = render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        for (let n = 0; n < 5; n += 1) {
            nextUpload();
        }

        await user.upload(
            picker(container, "file"),
            ["a", "b", "c", "d", "e", "f"].map(
                (name) => new File(["x"], `${name}.txt`),
            ),
        );

        expect(
            within(
                screen.getByRole("list", { name: "Attachments" }),
            ).getAllByRole("listitem"),
        ).toHaveLength(5);
        expect(api.uploadFile).toHaveBeenCalledTimes(5);
        expect(screen.getByRole("status").textContent).toContain(
            "Five files at most per message.",
        );
    });

    it("keeps files that finished uploading with the draft when the app is closed", async () => {
        const user = userEvent.setup();
        const upload = nextUpload();
        const first = render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.upload(
            picker(first.container, "file"),
            new File(["# Plan"], "launch-plan.md"),
        );
        await act(async () => upload.finish(uploadedFile()));
        first.unmount();

        render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        expect(
            within(screen.getByRole("list", { name: "Attachments" })).getByText(
                "launch-plan.md",
            ),
        ).toBeTruthy();
        expect(screen.getByRole("button", { name: "Send" })).toHaveProperty(
            "disabled",
            false,
        );
    });
});

describe("the command picker", () => {
    const commands = () => screen.queryByRole("list", { name: "Commands" });

    it("opens from / with every command in alphabetical order, whatever is typed", async () => {
        const user = userEvent.setup();
        render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.type(screen.getByLabelText("Message Donna"), "/pe");
        await user.click(screen.getByRole("button", { name: "Commands" }));

        const list = screen.getByRole("list", { name: "Commands" });
        expect(
            within(list)
                .getAllByText(/^\/\w+$/)
                .map((name) => name.textContent),
        ).toEqual([
            "/cost",
            "/decline",
            "/doc repo doc",
            "/eval",
            "/people",
            "/settings",
        ]);
        expect(within(list).getByText("The people I know about")).toBeTruthy();
        expect(
            screen
                .getByRole("button", { name: "Commands" })
                .getAttribute("aria-expanded"),
        ).toBe("true");
    });

    it("keeps the focus in the field when / is tapped, so the keyboard stays up", async () => {
        const user = userEvent.setup();
        render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );
        const field = screen.getByLabelText("Message Donna");

        await user.click(field);
        await user.click(screen.getByRole("button", { name: "Commands" }));

        expect(commands()).not.toBeNull();
        expect(document.activeElement).toBe(field);
    });

    it("puts the tapped command in the field in place of what was there, closes, and does not send", async () => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );
        const field = screen.getByLabelText("Message Donna");

        await user.type(field, "half a thought");
        await user.click(screen.getByRole("button", { name: "Commands" }));
        await user.click(
            within(screen.getByRole("list", { name: "Commands" })).getByText(
                "/people",
            ),
        );

        expect(screen.getByLabelText("Message Donna")).toHaveProperty(
            "value",
            "/people",
        );
        expect(commands()).toBeNull();
        expect(document.activeElement).toBe(
            screen.getByLabelText("Message Donna"),
        );
        expect(onSend).not.toHaveBeenCalled();
    });

    it("leaves a command that takes arguments in the field with a space after it, ready for them", async () => {
        const user = userEvent.setup();
        render(
            <Composer
                onSend={vi.fn()}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.click(screen.getByRole("button", { name: "Commands" }));
        await user.click(
            within(screen.getByRole("list", { name: "Commands" })).getByText(
                "/doc",
            ),
        );

        expect(screen.getByLabelText("Message Donna")).toHaveProperty(
            "value",
            "/doc ",
        );
        expect(document.activeElement).toBe(
            screen.getByLabelText("Message Donna"),
        );
    });

    it.each([
        [
            "Escape",
            async (user: ReturnType<typeof userEvent.setup>) =>
                user.keyboard("{Escape}"),
        ],
        [
            "tapping / again",
            async (user: ReturnType<typeof userEvent.setup>) =>
                user.click(screen.getByRole("button", { name: "Commands" })),
        ],
        [
            "tapping outside",
            async (user: ReturnType<typeof userEvent.setup>) =>
                user.click(document.body),
        ],
    ])("closes on %s without changing the draft", async (_case, close) => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={() => {}}
            />,
        );

        await user.type(screen.getByLabelText("Message Donna"), "keep me");
        await user.click(screen.getByRole("button", { name: "Commands" }));
        expect(commands()).not.toBeNull();

        await close(user);

        expect(commands()).toBeNull();
        expect(
            screen
                .getByRole("button", { name: "Commands" })
                .getAttribute("aria-expanded"),
        ).toBe("false");
        expect(screen.getByLabelText("Message Donna")).toHaveProperty(
            "value",
            "keep me",
        );
        expect(onSend).not.toHaveBeenCalled();
    });

    // AC-1, AC-4: the button shows the mode at a glance, and pressing it only asks to toggle: nothing is sent.
    it("shows discussion mode as pressed when it is on, and asks to toggle it without sending anything", async () => {
        const user = userEvent.setup();
        const onSend = vi.fn();
        const onToggle = vi.fn();
        const { rerender } = render(
            <Composer
                onSend={onSend}
                discussion={false}
                onToggleDiscussion={onToggle}
            />,
        );

        const button = screen.getByRole("button", { name: "Discussion mode" });

        expect(button.getAttribute("aria-pressed")).toBe("false");

        await user.click(button);

        expect(onToggle).toHaveBeenCalledTimes(1);
        expect(onSend).not.toHaveBeenCalled();

        rerender(
            <Composer
                onSend={onSend}
                discussion={true}
                onToggleDiscussion={onToggle}
            />,
        );

        expect(
            screen
                .getByRole("button", { name: "Discussion mode" })
                .getAttribute("aria-pressed"),
        ).toBe("true");
    });
});
