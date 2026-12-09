import type { ReactNode } from 'react';
import { ChecklistIcon, DiscussionIcon, FileIcon, FolderIcon, PencilIcon } from './icons';
import type { ListName } from './Lists';

/** What the tab bar switches between: the chat, or one of the lists. */
export type PhoneTab = 'chat' | ListName;

const TABS: { tab: PhoneTab; title: string; icon: ReactNode }[] = [
    { tab: 'chat', title: 'Chat', icon: <DiscussionIcon size={22} /> },
    { tab: 'projects', title: 'Projects', icon: <FolderIcon size={22} /> },
    { tab: 'tasks', title: 'Tasks', icon: <ChecklistIcon size={22} /> },
    { tab: 'drafts', title: 'Drafts', icon: <PencilIcon size={22} /> },
    { tab: 'files', title: 'Files', icon: <FileIcon size={22} /> },
];

/**
 * The phone's bottom bar: five equal tabs, an icon over a label, the chosen
 * one Shirt and heavier. No badges and no counts. Which one is chosen is
 * never remembered, so the app always opens on Chat.
 */
export function TabBar({
    selected,
    chatPanel,
    listPanel,
    inert = false,
    onSelect,
}: {
    selected: PhoneTab;
    /** The id of the chat's tabpanel. */
    chatPanel: string;
    /** The id of the lists' tabpanel, which shows whichever list is chosen. */
    listPanel: string;
    /** Under the viewer's sheet. */
    inert?: boolean;
    onSelect: (tab: PhoneTab) => void;
}) {
    return (
        <nav className="tabbar" role="tablist" aria-label="Donna" inert={inert}>
            {TABS.map(({ tab, title, icon }) => (
                <button
                    key={tab}
                    type="button"
                    className="tabbar__tab"
                    role="tab"
                    aria-selected={selected === tab}
                    aria-controls={tab === 'chat' ? chatPanel : listPanel}
                    onClick={() => onSelect(tab)}
                >
                    {icon}
                    <span>{title}</span>
                </button>
            ))}
        </nav>
    );
}
