import { Button } from '@/Components/ui/button';
import { sanitizeHtml } from '@/lib/utils';
import type { useAiSuggestion } from '@/hooks/useAiSuggestion';
import { AlertTriangleIcon, BrainIcon, CheckIcon, RefreshCwIcon, XIcon } from 'lucide-react';

interface Props {
    ai: ReturnType<typeof useAiSuggestion>;
    aiConfigured: boolean;
    summary?: string | null;
    onAccept: (content: string) => void;
}

/** AI config warning, suggestion (streaming / ready / failed) and summary for the conversation sidebar. */
export default function AiSuggestionPanel({ ai, aiConfigured, summary, onAccept }: Props) {
    return (
        <>
            {!aiConfigured && (
                <div className="mx-4 mt-4 flex items-start gap-2 text-xs text-warning bg-warning/10 border border-warning/20 rounded-lg px-3 py-2.5">
                    <AlertTriangleIcon className="h-3.5 w-3.5 shrink-0 mt-0.5" />
                    <span>
                        AI is not configured.{' '}
                        <a href={route('settings.ai')} className="underline font-medium">
                            Add an API key
                        </a>{' '}
                        to enable suggestions.
                    </span>
                </div>
            )}

            {ai.error && (
                <div className="p-4 border-b border-border bg-destructive/10">
                    <div className="flex items-start gap-2">
                        <AlertTriangleIcon className="h-4 w-4 text-destructive shrink-0 mt-0.5" />
                        <div className="flex-1 min-w-0">
                            <p className="text-xs font-semibold text-destructive">AI suggestion failed</p>
                            <p className="text-xs text-muted-foreground mt-0.5">{ai.error}</p>
                        </div>
                        <Button size="sm" variant="ghost" className="h-6 w-6 p-0 shrink-0" onClick={ai.clearError}>
                            <XIcon className="h-3 w-3" />
                        </Button>
                    </div>
                </div>
            )}

            {(ai.suggestion || ai.isRequesting) && (
                <div className="p-4 border-b border-border bg-info/10">
                    <div className="flex items-center gap-1.5 mb-2">
                        <BrainIcon className="h-4 w-4 text-info" />
                        <span className="text-xs font-semibold text-info">AI Suggestion</span>
                    </div>
                    {ai.isRequesting ? (
                        ai.streamingText ? (
                            <div className="text-xs text-foreground leading-relaxed bg-background rounded-md p-2.5 border border-info/20 max-h-40 overflow-y-auto whitespace-pre-wrap">
                                {ai.streamingText}
                                <span className="inline-block w-0.5 h-3 bg-info ml-0.5 animate-pulse align-middle" />
                            </div>
                        ) : (
                            <div className="space-y-2 py-1">
                                {[1, 2, 3].map((i) => (
                                    <div key={i} className={`h-3 bg-info/25 rounded animate-pulse ${i === 3 ? 'w-3/5' : ''}`} />
                                ))}
                            </div>
                        )
                    ) : (
                        <>
                            <div
                                className="text-xs text-foreground leading-relaxed bg-background rounded-md p-2.5 mb-2 border border-info/20 max-h-40 overflow-y-auto"
                                dangerouslySetInnerHTML={{ __html: sanitizeHtml(ai.suggestion?.content ?? '') }}
                            />
                            <div className="flex gap-2">
                                <Button
                                    size="sm"
                                    className="flex-1 h-7 text-xs"
                                    onClick={() => {
                                        const content = ai.accept();
                                        if (content) onAccept(content);
                                    }}
                                >
                                    <CheckIcon className="h-3 w-3 mr-1" /> Accept
                                </Button>
                                <Button size="sm" variant="outline" className="h-7 text-xs" onClick={ai.request}>
                                    <RefreshCwIcon className="h-3 w-3 mr-1" /> Retry
                                </Button>
                                <Button size="sm" variant="ghost" className="h-7 w-7 p-0" onClick={ai.dismiss}>
                                    <XIcon className="h-3 w-3" />
                                </Button>
                            </div>
                        </>
                    )}
                </div>
            )}

            {summary && (
                <div className="p-4 border-b border-border">
                    <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide mb-1.5">AI Summary</p>
                    <p className="text-xs text-foreground leading-relaxed whitespace-pre-wrap">{summary}</p>
                </div>
            )}
        </>
    );
}
