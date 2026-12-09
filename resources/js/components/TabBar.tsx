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
export function TabBar({ selected, inert = false, onSelect }: { selected: PhoneTab; /** Under the viewer's sheet. */ inert?: boolean; onSelect: (tab: PhoneTab) => void }) {
    return (
        <nav className="tabbar" role="tablist" aria-label="Donna" inert={inert}>
            {TABS.map(({ tab, title, icon }) => (
                <button key={tab} type="button" className="tabbar__tab" role="tab" aria-selected={selected === tab} onClick={() => onSelect(tab)}>
                    {icon}
                    <span>{title}</span>
                </button>
            ))}
        </nav>
    );
}
