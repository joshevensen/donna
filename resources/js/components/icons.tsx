/*
 | The handful of icons the app uses, drawn inline so nothing is fetched and
 | the stroke takes the surrounding text color.
 */

interface IconProps {
    size?: number;
}

function Icon({ size = 16, strokeWidth = 2, children }: IconProps & { strokeWidth?: number; children: React.ReactNode }) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={strokeWidth}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            {children}
        </svg>
    );
}

export function AlertIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <circle cx="12" cy="12" r="9" />
            <path d="M12 8v5" />
            <path d="M12 16.5v.01" />
        </Icon>
    );
}

export function RetryIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M3 12a9 9 0 0 1 15.5-6.3L21 8" />
            <path d="M21 3v5h-5" />
            <path d="M21 12a9 9 0 0 1-15.5 6.3L3 16" />
            <path d="M3 21v-5h5" />
        </Icon>
    );
}

export function OfflineIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M2 8.8a15 15 0 0 1 4.2-2.6" />
            <path d="M22 8.8a15 15 0 0 0-9.4-4.7" />
            <path d="M5 12.9a10 10 0 0 1 3.5-2" />
            <path d="M19 12.9a10 10 0 0 0-3.3-1.9" />
            <path d="M8.5 16.4a5 5 0 0 1 7 0" />
            <path d="M12 20h.01" />
            <path d="M3 3l18 18" />
        </Icon>
    );
}

export function CopyIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.8} {...props}>
            <rect x="9" y="9" width="11" height="11" rx="2" />
            <path d="M5 15V6a2 2 0 0 1 2-2h9" />
        </Icon>
    );
}

export function SendIcon(props: IconProps) {
    return (
        <Icon strokeWidth={2.2} {...props}>
            <path d="M12 19V5" />
            <path d="M5 12l7-7 7 7" />
        </Icon>
    );
}

export function DiscussionIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z" />
        </Icon>
    );
}

export function PlusIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M12 5v14" />
            <path d="M5 12h14" />
        </Icon>
    );
}

export function CloseIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M6 6l12 12" />
            <path d="M18 6L6 18" />
        </Icon>
    );
}

export function FileIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.7} {...props}>
            <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z" />
            <path d="M14 3v5h5" />
        </Icon>
    );
}

export function PhotoIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.7} {...props}>
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <circle cx="9" cy="10" r="1.6" />
            <path d="M21 16l-5-5-8 8" />
        </Icon>
    );
}

export function ChevronIcon({ direction, ...props }: IconProps & { direction: 'left' | 'right' | 'up' | 'down' }) {
    const path = { left: 'M15 6l-6 6 6 6', right: 'M9 6l6 6-6 6', up: 'M6 15l6-6 6 6', down: 'M6 9l6 6 6-6' }[direction];

    return (
        <Icon {...props}>
            <path d={path} />
        </Icon>
    );
}

export function ExternalIcon(props: IconProps) {
    return (
        <Icon strokeWidth={2.2} {...props}>
            <path d="M7 17L17 7" />
            <path d="M8 7h9v9" />
        </Icon>
    );
}

/** A repo: a closed book. */

export function IssueIcon(props: IconProps) {
    return (
        <Icon strokeWidth={2.2} {...props}>
            <circle cx="12" cy="12" r="8" />
            <circle cx="12" cy="12" r="2" fill="currentColor" />
        </Icon>
    );
}

export function PullRequestIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.7} {...props}>
            <circle cx="6" cy="6" r="2.5" />
            <circle cx="6" cy="18" r="2.5" />
            <circle cx="18" cy="18" r="2.5" />
            <path d="M6 8.5v7" />
            <path d="M18 15.5V10a3 3 0 0 0-3-3h-4" />
            <path d="M13 5l-2 2 2 2" />
        </Icon>
    );
}

/** A milestone: a flag. */
export function MilestoneIcon(props: IconProps) {
    return (
        <Icon {...props}>
            <path d="M4 21V4" />
            <path d="M4 4h12l-2 4 2 4H4" />
        </Icon>
    );
}

/** Passed. */
export function CheckIcon(props: IconProps) {
    return (
        <Icon strokeWidth={2.6} {...props}>
            <path d="M5 12.5l4.5 4.5L19 7.5" />
        </Icon>
    );
}

/** Failed. */
export function CrossIcon(props: IconProps) {
    return (
        <Icon strokeWidth={2.6} {...props}>
            <path d="M7 7l10 10" />
            <path d="M17 7L7 17" />
        </Icon>
    );
}

/** Still running: a dashed ring. It doesn't spin; the typing dots are the only motion. */
export function RunningIcon({ size = 16 }: IconProps) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.6} strokeLinecap="round" strokeDasharray="3 3.2" aria-hidden="true">
            <circle cx="12" cy="12" r="8" />
        </svg>
    );
}

/** Skipped: a bar. */
export function SkipIcon(props: IconProps) {
    return (
        <Icon strokeWidth={2.6} {...props}>
            <path d="M7 12h10" />
        </Icon>
    );
}

/* The tab bar's: a folder for Projects, a checklist for Tasks, a pencil for Drafts. */

export function FolderIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.8} {...props}>
            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
        </Icon>
    );
}

export function ChecklistIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.8} {...props}>
            <path d="M10 6h10" />
            <path d="M10 12h10" />
            <path d="M10 18h10" />
            <path d="M4 6l1.5 1.5L8 5" />
            <path d="M4 12l1.5 1.5L8 11" />
            <path d="M4 18l1.5 1.5L8 17" />
        </Icon>
    );
}

export function PencilIcon(props: IconProps) {
    return (
        <Icon strokeWidth={1.8} {...props}>
            <path d="M4 20h4L19 9l-4-4L4 16z" />
            <path d="M13.5 6.5l4 4" />
        </Icon>
    );
}
