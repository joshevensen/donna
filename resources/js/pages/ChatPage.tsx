import { useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { api, ApiError } from '../api/client';
import type { Me, Source } from '../api/types';
import { AppHeader } from '../components/AppHeader';
import { AttachmentViewer } from '../components/AttachmentViewer';
import { Composer } from '../components/Composer';
import { DocViewer } from '../components/DocViewer';
import { FileViewer } from '../components/FileViewer';
import { AlertIcon, OfflineIcon } from '../components/icons';
import { DraftList, FileList, LISTS, type ListName, ProjectList, TaskList } from '../components/Lists';
import { RepoViewer } from '../components/RepoViewer';
import { SettingsSheet } from '../components/SettingsSheet';
import { SourcesSheet } from '../components/SourcesSheet';
import { type PhoneTab, TabBar } from '../components/TabBar';
import { TaskViewer } from '../components/TaskViewer';
import { Thread, type ThreadHandle } from '../components/Thread';
import { WorkViewer } from '../components/WorkViewer';
import { useAppActions } from '../hooks/useAppActions';
import { useEvalMode } from '../hooks/useEvalMode';
import { useSession } from '../hooks/useSession';
import { useKeyboardViewport } from '../hooks/useKeyboardViewport';
import { useMessages } from '../hooks/useMessages';
import type { AttachedFile } from '../lib/attachments';
import { ANSWER_FAILED, formatCosts, formatModels, formatPeople } from '../lib/answers';
import { COMMANDS, type ParsedCommand, parseCommand } from '../lib/commands';
import { buildRows } from '../lib/timeline';
import { type ViewEntry, type ViewTarget, viewKey } from '../lib/viewing';

/** Wide enough for the lists to sit in a column beside the chat instead of under a tab bar. The same line the stylesheet draws. */
const WIDE = '(min-width: 768px)';

/** The commands that answer in words, each from one read-only endpoint, formatted here. */
const ANSWERS = {
    cost: () => api.costs().then(formatCosts),
    models: () => api.models().then(formatModels),
    people: () => api.people().then(formatPeople),
} satisfies Partial<Record<ParsedCommand['name'], () => Promise<string>>>;

/** What to say when the server refused a command's arguments: its first reason, or how the command is used. */
function refusal(error: ApiError, fallback: string): string {
    return Object.values(error.errors)[0]?.[0] ?? fallback;
}

function usage(name: ParsedCommand['name']): string {
    return COMMANDS.find((command) => command.name === name)?.usage ?? ANSWER_FAILED;
}

function useWide(): boolean {
    const [wide, setWide] = useState(() => window.matchMedia(WIDE).matches);

    useEffect(() => {
        const query = window.matchMedia(WIDE);
        const onChange = () => setWide(query.matches);

        query.addEventListener('change', onChange);

        return () => query.removeEventListener('change', onChange);
    }, []);

    return wide;
}

/**
 * The whole app: the conversation and its input, and the read-only lists
 * under a header with what Donna has cost. From 768px the lists are a fixed
 * column on the left and the page scrolls the chat beside them; on a phone
 * a tab bar switches between the chat and one list. Whatever is opened (a
 * file, a task, or a repo and the issue, pull request or doc opened from
 * it) shows in the lists column, or over everything on a phone.
 */
export function ChatPage({ me }: { me: Me }) {
    const shell = useRef<HTMLDivElement>(null);
    const thread = useRef<ThreadHandle>(null);
    const chatColumn = useRef<HTMLElement>(null);
    const dock = useRef<HTMLDivElement>(null);
    const conversation = useMessages();
    const { run, subscribed } = useAppActions();
    const [sheet, setSheet] = useState<Source[] | null>(null);
    const [settings, setSettings] = useState(false);
    // What the viewer holds. The last entry is the one on show; the ones under it wait for Back.
    const [viewing, setViewing] = useState<ViewEntry[]>([]);
    // The list in the lists column, and on a phone the tab on show. Neither is remembered: a reload opens on Chat.
    const [list, setList] = useState<ListName>('projects');
    const [phoneTab, setPhoneTab] = useState<PhoneTab>('chat');
    const wide = useWide();
    const panel = useId();
    const chatPanel = useId();

    // What was pressed to open the viewer, so closing it puts the keyboard's place back there.
    const opener = useRef<HTMLElement | null>(null);
    const refocus = useRef(false);

    // On a phone the app is what rides above the keyboard: the chat's input, and the file's editor too.
    useKeyboardViewport(shell, !wide);

    // Two columns: the input is pinned over the page, so the thread leaves room under its last message for
    // however tall the input is now. Growing it while at the bottom keeps the last message in sight.
    useEffect(() => {
        const column = chatColumn.current;
        const docked = dock.current;

        if (!wide || !column || !docked) {
            return;
        }

        const page = document.scrollingElement ?? document.documentElement;
        const observer = new ResizeObserver(() => {
            const atBottom = page.scrollHeight - window.innerHeight - window.scrollY < 2;

            column.style.setProperty('--dock-height', `${docked.offsetHeight}px`);

            if (atBottom) {
                window.scrollTo(0, page.scrollHeight);
            }
        });

        observer.observe(docked);

        return () => {
            observer.disconnect();
            column.style.removeProperty('--dock-height');
        };
    }, [wide]);

    const { items, typing, fileStates, addNote, send, noteFile, declineAll, take } = conversation;

    const rows = useMemo(
        () => buildRows(items, { timeZone: me.timezone, now: new Date(), typing, fileStates }),
        [items, me.timezone, typing, fileStates],
    );

    /** Open something from the chat: it replaces whatever the viewer held. */
    const openViewer = useCallback((target: ViewTarget) => {
        const pressed = document.activeElement;

        // Only a button goes back into focus afterwards: focusing the message field would raise the keyboard.
        opener.current = pressed instanceof HTMLButtonElement ? pressed : null;

        setSheet(null);
        setViewing([{ target, from: null }]);
    }, []);

    const openFile = useCallback((id: number) => openViewer({ kind: 'file', id }), [openViewer]);

    /** Open something from inside the viewer, over what is there. `from` names what Back returns to. */
    const openOver = useCallback((target: ViewTarget, from: string) => setViewing((stack) => [...stack, { target, from }]), []);

    const goBack = useCallback(() => setViewing((stack) => stack.slice(0, -1)), []);

    const closeViewer = useCallback(() => {
        refocus.current = true;
        setViewing([]);
    }, []);

    const open = viewing.length > 0;

    // Once the viewer has gone, the list or chat under it can take focus again.
    useEffect(() => {
        if (open || !refocus.current) {
            return;
        }

        if (opener.current?.isConnected) {
            opener.current.focus({ preventScroll: true });
        }

        opener.current = null;
        refocus.current = false;
    }, [open]);

    /** A tab in the tab bar: the chat, or a list in its place. */
    const choosePhoneTab = useCallback((tab: PhoneTab) => {
        setPhoneTab(tab);

        if (tab !== 'chat') {
            setList(tab);
        }
    }, []);

    // Eval mode lives on the server too: `/eval` turns it either way.
    const { signedIn } = useSession();
    const toggleEval = useEvalMode({ me, signedIn, take, addNote });

    /** Answer a command on this device. The command and its answer are notes: gone on reload, never sent. */
    const answer = useCallback(
        (command: ParsedCommand) => {
            const failed = () => addNote(ANSWER_FAILED);

            switch (command.name) {
                case 'settings':
                    return;

                case 'eval':
                    void toggleEval();

                    return;

                case 'cost':
                case 'models':
                case 'people':
                    ANSWERS[command.name]()
                        .then((text) => addNote(text))
                        .catch(failed);

                    return;

                // A tightening, so it needs no confirmation: nothing waiting can run after this.
                case 'decline':
                    declineAll()
                        .then((declined) =>
                            addNote(declined === 0 ? 'Nothing was waiting for your approval.' : `Declined ${declined === 1 ? 'the one thing' : `all ${declined} things`} that ${declined === 1 ? 'was' : 'were'} waiting. Nothing was posted or changed.`),
                        )
                        .catch(failed);

                    return;

                case 'doc': {
                    const [repo, rest] = command.args;

                    // Missing or malformed: say how it is used. Nothing is looked up.
                    if (repo === undefined || rest === undefined) {
                        addNote(usage(command.name));

                        return;
                    }

                    api.lookup({ command: 'doc', repo, q: rest })
                        .then((found) => {
                            const [only, ...others] = found.matches;

                            if (only === undefined) {
                                addNote(found.message ?? "I couldn't find that.");

                                return;
                            }

                            // One match opens at once, and leaves its card behind so it can be opened again.
                            if (others.length === 0) {
                                openViewer({ kind: only.type, id: only.id });
                            }

                            addNote(others.length === 0 ? '' : (found.message ?? 'More than one matches. Which one?'), 'donna', {
                                kind: 'matches',
                                matches: found.matches,
                            });
                        })
                        // The server refused what was typed (a 422): say what it said, or how the command is used.
                        .catch((error) => (error instanceof ApiError && error.status === 422 ? addNote(refusal(error, usage(command.name))) : failed()));
                }
            }
        },
        [addNote, declineAll, openViewer, toggleEval],
    );

    // Discussion mode lives on the server, so every device shows the same state. Turning it either way sends nothing.
    const toggleDiscussion = useCallback(() => {
        api.setDiscussion(!me.discussion)
            .then(signedIn)
            .catch(() => addNote('I couldn\u2019t change discussion mode. Try again.'));
    }, [me.discussion, signedIn, addNote]);

    const onSend = useCallback(
        (text: string, files: AttachedFile[] = []) => {
            // A message with files is always for Donna, whatever its text starts with.
            const command = files.length > 0 ? null : parseCommand(text);

            // Slash commands are answered here. They never reach Donna and cost nothing.
            if (command?.name === 'settings') {
                setSettings(true);

                return;
            }

            thread.current?.scrollToBottom();

            if (command === null) {
                send(text, files);

                return;
            }

            addNote(text, 'josh');
            answer(command);
        },
        [addNote, answer, send],
    );

    const closeSheet = useCallback(() => setSheet(null), []);
    const closeSettings = useCallback(() => setSettings(false), []);

    const listTitle = LISTS.find((candidate) => candidate.name === list)?.title ?? '';

    // A list is only fetched while it shows: always beside the chat, and on a phone only in place of it.
    const showsList = wide || phoneTab !== 'chat';

    return (
        <div className="app" ref={shell} data-keyboard="closed" data-tab={phoneTab} data-viewing={open}>
            <aside className="side">
                <AppHeader costs={conversation.costs} />

                {wide && (
                    <div className="tabs side__tabs" role="tablist" aria-label="Lists">
                        {LISTS.map(({ name, title }) => (
                            <button key={name} type="button" className="tab" role="tab" aria-selected={list === name} aria-controls={panel} onClick={() => setList(name)}>
                                {title}
                            </button>
                        ))}
                    </div>
                )}

                <div className="side__body" id={panel} role="tabpanel" aria-label={listTitle}>
                    {showsList &&
                        (list === 'projects' ? (
                            <ProjectList key="projects" />
                        ) : list === 'tasks' ? (
                            <TaskList key="tasks" onOpen={openViewer} />
                        ) : list === 'drafts' ? (
                            <DraftList key="drafts" onOpen={openViewer} />
                        ) : (
                            <FileList key="files" fileStates={fileStates} onOpen={openViewer} />
                        ))}
                </div>

                {/* Keyed by what each shows, so opening another starts clean instead of showing the last one's text for a moment.
                    Everything under the top one stays mounted and hidden, so Back finds it where it was left. */}
                {viewing.map((entry, depth) => {
                    const { kind, id } = entry.target;
                    const key = viewKey(entry, depth);
                    const view = { id, active: depth === viewing.length - 1, back: entry.from, timeZone: me.timezone, onBack: goBack, onClose: closeViewer };

                    switch (kind) {
                        case 'file':
                            return <FileViewer key={key} id={id} busy={typing} timeZone={me.timezone} onClose={closeViewer} onFile={noteFile} />;
                        case 'repo':
                            return <RepoViewer key={key} {...view} onOpen={openOver} />;
                        case 'issue':
                        case 'pull_request':
                            return <WorkViewer key={key} kind={kind} {...view} onOpen={openOver} />;
                        case 'document':
                            return <DocViewer key={key} {...view} />;
                        case 'task':
                            return <TaskViewer key={key} {...view} onOpen={openOver} />;
                        case 'attachment':
                            return <AttachmentViewer key={key} {...view} />;
                    }
                })}
            </aside>

            {/* On a phone the viewer covers everything, so the chat is out of reach of the keyboard and screen readers until it closes. */}
            <main className="chatcol" ref={chatColumn} inert={open && !wide}>
                <div className="chat" id={chatPanel} role={wide ? undefined : 'tabpanel'} aria-label={wide ? undefined : 'Chat'}>
                    <div className="chat__status-bar" />

                    <Thread
                        ref={thread}
                        rows={rows}
                        timeZone={me.timezone}
                        pageScroll={wide}
                        hasOlder={conversation.hasOlder}
                        loadingOlder={conversation.loadingOlder}
                        onLoadOlder={conversation.loadOlder}
                        onRetrySend={conversation.retrySend}
                        onDiscardSend={conversation.discardSend}
                        onRetryReply={conversation.retryReply}
                        onShowSources={setSheet}
                        onOpenFile={openFile}
                        onOpen={openViewer}
                        runAction={run}
                        onDecide={conversation.decide}
                    />

                    {/* What sits under the messages: pinned to the bottom of the chat column when the page scrolls. */}
                    <div className="chat__dock" ref={dock}>
                        {conversation.offline && (
                            <div className="offline" role="status">
                                <span className="offline__icon">
                                    <OfflineIcon size={18} />
                                </span>
                                <span>You&rsquo;re offline. Messages will send when you&rsquo;re back.</span>
                            </div>
                        )}

                        {conversation.failedJobs > 0 && (
                            <div className="offline" role="status">
                                <span className="offline__icon">
                                    <AlertIcon size={18} />
                                </span>
                                <span>Something failed behind the scenes. She may not be remembering everything until it&rsquo;s fixed.</span>
                            </div>
                        )}

                        <Composer onSend={onSend} discussion={me.discussion} onToggleDiscussion={toggleDiscussion} />
                    </div>

                    {sheet !== null && <SourcesSheet sources={sheet} onClose={closeSheet} onOpen={openViewer} />}

                    {settings && <SettingsSheet run={run} subscribed={subscribed} onClose={closeSettings} />}
                </div>
            </main>

            {!wide && <TabBar selected={phoneTab} chatPanel={chatPanel} listPanel={panel} inert={open} onSelect={choosePhoneTab} />}
        </div>
    );
}
