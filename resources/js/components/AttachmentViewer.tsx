import { api, fileContentUrl } from '../api/client';
import { Body } from './FileViewer';
import { ExternalIcon } from './icons';
import { Leave, useRemote, ViewerPanel, type ViewProps } from './ViewerFrame';

/**
 * A file sent to a Code Task (a mockup page, a note), opened from the task
 * view: shown as the file viewer shows it, but read-only. No Edit and no
 * keep switch: a task's files are changed through the chat.
 */
export function AttachmentViewer({ id, active, back, onBack, onClose }: ViewProps) {
    const remote = useRemote(() => api.file(id));
    const file = remote.data;

    return (
        <ViewerPanel
            label={file?.name ?? 'Attachment'}
            active={active}
            back={back}
            onBack={onBack}
            onClose={onClose}
            remote={remote}
            loaded={file !== null}
            missingText="This file was deleted. Ask Donna to bring it back."
            header={
                file !== null && (
                    <header className="viewer__header">
                        <div className="viewer__bar">
                            <Leave back={back} onBack={onBack} onClose={onClose} />
                            <h2 className="viewer__name">{file.name}</h2>
                            {(file.kind === 'pdf' || file.kind === 'image') && (
                                <a className="viewer__github" href={fileContentUrl(file.id)} target="_blank" rel="noopener">
                                    Open original
                                    <ExternalIcon size={14} />
                                </a>
                            )}
                        </div>
                        <p className="viewer__sub">Read-only</p>
                    </header>
                )
            }
        >
            {file !== null && <Body file={file} />}
        </ViewerPanel>
    );
}
