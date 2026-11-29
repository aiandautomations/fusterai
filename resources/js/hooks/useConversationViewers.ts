import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import type { PageProps } from '@/types';

type Viewer = { id: number; name: string };

/**
 * Other agents currently viewing a conversation (collision detection).
 * The presence channel includes the current user, so they are filtered out here.
 */
export function useConversationViewers(conversationId: number): Viewer[] {
    const { auth } = usePage<PageProps>().props;
    const [viewers, setViewers] = useState<Viewer[]>([]);

    useEffect(() => {
        const name = `conversation.${conversationId}.presence`;

        window.Echo?.join(name)
            ?.here((members: Viewer[]) => setViewers(members))
            ?.joining((member: Viewer) => setViewers((v) => [...v.filter((x) => x.id !== member.id), member]))
            ?.leaving((member: Viewer) => setViewers((v) => v.filter((x) => x.id !== member.id)));

        return () => {
            window.Echo?.leave(name);
            setViewers([]);
        };
    }, [conversationId]);

    return viewers.filter((v) => v.id !== auth.user.id);
}
