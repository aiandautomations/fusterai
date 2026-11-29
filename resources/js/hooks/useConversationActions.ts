import { router } from '@inertiajs/react';
import type { Conversation, Folder, Tag } from '@/types';

type ActionConversation = Pick<Conversation, 'id' | 'mailbox_id'> & { tags?: Tag[]; folders?: Folder[] };

// Partial reloads keep the inbox list, counts and the open conversation in sync.
const LIST = ['selected', 'conversations', 'counts', 'tabCounts'];
const visit = (only: string[]) => ({ preserveState: true, preserveScroll: true, only });

/** Conversation actions shared by the inbox's email and chat views. */
export function useConversationActions(conversation: ActionConversation, isFollowing: boolean) {
    const base = `/conversations/${conversation.id}`;
    const tagIds = (conversation.tags ?? []).map((tag) => tag.id);
    const folderIds = (conversation.folders ?? []).map((folder) => folder.id);

    const syncTags = (ids: number[]) => router.post(`${base}/tags`, { tag_ids: ids }, visit([...LIST, 'isFollowing', 'survey']));
    const syncFolders = (ids: number[]) =>
        router.post(`${base}/folders`, { folder_ids: ids }, visit(['selected', 'isFollowing', 'survey']));

    return {
        tagIds,
        folderIds,
        updateStatus: (status: string) => router.patch(`${base}/status`, { status }, visit(LIST)),
        updatePriority: (priority: string) => router.patch(`${base}/priority`, { priority }, visit(LIST)),
        snoozeFor: (minutes: number) =>
            router.patch(`${base}/snooze`, { until: new Date(Date.now() + minutes * 60 * 1000).toISOString() }, visit(LIST)),
        changeMailbox: (mailboxId: number) => {
            if (mailboxId !== conversation.mailbox_id) router.patch(`${base}/mailbox`, { mailbox_id: mailboxId }, visit(LIST));
        },
        assignTo: (userId: string) =>
            router.patch(`${base}/assign`, { user_id: userId || null }, visit([...LIST, 'isFollowing', 'survey'])),
        addTag: (tagId: number) => {
            if (!tagIds.includes(tagId)) syncTags([...tagIds, tagId]);
        },
        removeTag: (tagId: number) => syncTags(tagIds.filter((id) => id !== tagId)),
        addFolder: (folderId: number) => syncFolders([...folderIds, folderId]),
        removeFolder: (folderId: number) => syncFolders(folderIds.filter((id) => id !== folderId)),
        // The star endpoint returns JSON, so it is called directly rather than as an Inertia visit.
        toggleStar: () => window.axios.post(`${base}/star`).then(() => router.reload({ only: ['selected', 'conversations', 'counts'] })),
        toggleFollow: () =>
            isFollowing
                ? router.delete(`${base}/follow`, visit(['selected', 'isFollowing']))
                : router.post(`${base}/follow`, {}, visit(['selected', 'isFollowing'])),
    };
}

export type ConversationActions = ReturnType<typeof useConversationActions>;
