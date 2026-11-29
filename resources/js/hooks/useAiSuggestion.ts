import { useCallback, useEffect, useRef, useState } from 'react';

type Suggestion = { id: number | null; content: string };

const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

/**
 * AI reply suggestion for a conversation: request it, stream it in over the
 * conversation channel, and accept or dismiss it.
 */
export function useAiSuggestion(conversationId: number, initial: Suggestion | null) {
    const [suggestion, setSuggestion] = useState<Suggestion | null>(initial);
    const [streamingText, setStreamingText] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [isRequesting, setIsRequesting] = useState(false);
    const timeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const clearTimer = useCallback(() => {
        if (timeoutRef.current) clearTimeout(timeoutRef.current);
    }, []);

    useEffect(() => {
        const ch = window.Echo?.private(`conversation.${conversationId}`);

        ch?.listen('.text_delta', (e: { delta: string }) => setStreamingText((prev) => prev + e.delta));
        ch?.listen('.ai.suggestion.ready', (e: { suggestion_id: number; content: string }) => {
            clearTimer();
            setStreamingText('');
            setSuggestion({ id: e.suggestion_id, content: e.content });
            setIsRequesting(false);
            setError(null);
        });
        ch?.listen('.ai.suggestion.failed', (e: { reason: string }) => {
            clearTimer();
            setStreamingText('');
            setIsRequesting(false);
            setError(e.reason);
        });

        // Only remove our own listeners; the page may share this channel for other events.
        return () => {
            ch?.stopListening('.text_delta');
            ch?.stopListening('.ai.suggestion.ready');
            ch?.stopListening('.ai.suggestion.failed');
            clearTimer();
        };
    }, [clearTimer, conversationId]);

    async function request() {
        setIsRequesting(true);
        setSuggestion(null);
        setStreamingText('');
        setError(null);

        // Safety net: if no response in 90s, unblock the UI
        clearTimer();
        timeoutRef.current = setTimeout(() => {
            setIsRequesting(false);
            setStreamingText('');
            setError('Request timed out. The AI may be unavailable or overloaded.');
        }, 90_000);

        try {
            const res = await fetch(`/ai/conversations/${conversationId}/suggest-reply`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf() },
            });
            if (!res.ok) {
                clearTimer();
                setIsRequesting(false);
                setError('Failed to queue suggestion. Please try again.');
            }
        } catch {
            clearTimer();
            setIsRequesting(false);
            setError('Network error. Please check your connection.');
        }
    }

    /** Marks the suggestion accepted and returns its content for the editor. */
    function accept(): string | null {
        if (!suggestion) return null;
        if (suggestion.id) {
            fetch(`/ai/suggestions/${suggestion.id}/accept`, { method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrf() } });
        }
        const content = suggestion.content;
        setSuggestion(null);
        return content;
    }

    return {
        suggestion,
        streamingText,
        error,
        isRequesting,
        request,
        accept,
        dismiss: () => setSuggestion(null),
        clearError: () => setError(null),
    };
}
