import { useEffect, useState, type ReactNode } from 'react';
import ConversationInspector from '@/Components/conversations/ConversationInspector';
import SlotRenderer from '@/Components/SlotRenderer';
import { cn } from '@/lib/utils';
import type { ConversationActions } from '@/hooks/useConversationActions';
import type { Conversation, Folder, Mailbox, Tag, User } from '@/types';
import { PanelRightCloseIcon, PanelRightOpenIcon, XIcon } from 'lucide-react';

const STORAGE_KEY = 'conversation.inspector.open';

/** Open/closed state for the details panel: remembered on desktop, a slide-over on mobile. */
export function useConversationSidebar() {
    const [desktopOpen, setDesktopOpen] = useState(() => window.localStorage.getItem(STORAGE_KEY) !== '0');
    const [mobileOpen, setMobileOpen] = useState(false);

    useEffect(() => {
        window.localStorage.setItem(STORAGE_KEY, desktopOpen ? '1' : '0');
    }, [desktopOpen]);

    return { desktopOpen, mobileOpen, toggleDesktop: () => setDesktopOpen((v) => !v), setMobileOpen };
}

type SidebarState = ReturnType<typeof useConversationSidebar>;

/** Header button(s) that show or hide the details panel (desktop toggle + mobile opener). */
export function SidebarToggle({ sidebar }: { sidebar: SidebarState }) {
    const cls =
        'h-8 w-8 items-center justify-center rounded-lg text-muted-foreground hover:text-foreground hover:bg-muted/60 transition-colors';
    return (
        <>
            <button
                type="button"
                onClick={sidebar.toggleDesktop}
                title={sidebar.desktopOpen ? 'Hide details panel' : 'Show details panel'}
                className={cn('hidden md:inline-flex', cls)}
            >
                {sidebar.desktopOpen ? <PanelRightCloseIcon className="h-4 w-4" /> : <PanelRightOpenIcon className="h-4 w-4" />}
            </button>
            <button
                type="button"
                onClick={() => sidebar.setMobileOpen(true)}
                title="Open details"
                className={cn('inline-flex md:hidden', cls)}
            >
                <PanelRightOpenIcon className="h-4 w-4" />
            </button>
        </>
    );
}

interface Props {
    sidebar: SidebarState;
    conversation: Conversation & { followers?: Pick<User, 'id' | 'name' | 'avatar'>[]; folders?: Folder[] };
    actions: ConversationActions;
    agents: { id: number; name: string; avatar?: string; status?: string }[];
    tags: Tag[];
    folders: Folder[];
    mailboxes: Mailbox[];
    isFollowing: boolean;
    survey?: { rating: number; responded_at: string } | null;
    /** Extra content above the details (e.g. the AI suggestion panel for email). */
    top?: ReactNode;
}

/** Details panel for a conversation in the inbox: column on desktop, slide-over on mobile. */
export default function ConversationSidebar({
    sidebar,
    conversation,
    actions,
    agents,
    tags,
    folders,
    mailboxes,
    isFollowing,
    survey,
    top,
}: Props) {
    return (
        <>
            {sidebar.mobileOpen && (
                <div className="fixed inset-0 z-40 bg-black/50 md:hidden" onClick={() => sidebar.setMobileOpen(false)} />
            )}
            <div
                className={cn(
                    'shrink-0 bg-background flex-col overflow-y-auto',
                    // Mobile: slide-over from the right
                    sidebar.mobileOpen ? 'flex fixed inset-y-0 right-0 z-50 w-80 shadow-2xl' : 'hidden',
                    // Desktop: fixed column, collapsible
                    sidebar.desktopOpen
                        ? 'md:flex md:static md:z-auto md:w-[17rem] md:shadow-none md:border-l md:border-border'
                        : 'md:hidden',
                )}
            >
                {sidebar.mobileOpen && (
                    <div className="flex md:hidden items-center justify-between px-4 py-3 border-b border-border shrink-0">
                        <span className="text-sm font-semibold">Details</span>
                        <button
                            type="button"
                            onClick={() => sidebar.setMobileOpen(false)}
                            className="rounded-lg p-1.5 hover:bg-muted/70 transition-colors"
                            aria-label="Close details"
                        >
                            <XIcon className="h-4 w-4" />
                        </button>
                    </div>
                )}
                {top}
                <ConversationInspector
                    className="shrink-0 overflow-visible"
                    conversation={conversation}
                    agents={agents}
                    tags={tags}
                    folders={folders}
                    // Only active mailboxes can receive a moved conversation.
                    mailboxes={mailboxes.filter((mailbox) => mailbox.active !== false)}
                    selectedFolderIds={actions.folderIds}
                    isFollowing={isFollowing}
                    onStatusChange={actions.updateStatus}
                    onPriorityChange={actions.updatePriority}
                    onAssignChange={actions.assignTo}
                    onMailboxChange={actions.changeMailbox}
                    onAddTag={actions.addTag}
                    onRemoveTag={actions.removeTag}
                    onAddFolder={actions.addFolder}
                    onRemoveFolder={actions.removeFolder}
                    onToggleFollow={actions.toggleFollow}
                    onToggleStar={actions.toggleStar}
                />
                <SlotRenderer
                    name="conversation.sidebar.bottom"
                    props={{ conversation, survey, conversationStatus: conversation.status }}
                />
            </div>
        </>
    );
}
