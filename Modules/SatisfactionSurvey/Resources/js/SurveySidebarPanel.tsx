import CsatRating from '@/Components/CsatRating';

interface SurveyData {
    rating: number; // 1–5
    responded_at: string;
}

interface Props {
    survey?: SurveyData | null;
    conversationStatus?: string;
}

export default function SurveySidebarPanel({ survey, conversationStatus }: Props) {
    if (!survey && conversationStatus !== 'closed') return null;

    return (
        <div className="p-4 border-b border-border">
            <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide mb-2">CSAT</p>

            {survey ? (
                <div className="space-y-0.5">
                    <CsatRating rating={survey.rating} className="text-sm" />
                    <p className="text-xs text-muted-foreground">{new Date(survey.responded_at).toLocaleDateString()}</p>
                </div>
            ) : (
                <p className="text-xs text-muted-foreground italic">Survey sent — awaiting response</p>
            )}
        </div>
    );
}

/*
 * ── How to register this component in the frontend ───────────────────────────
 *
 * In resources/js/app.tsx (or a module bootstrap file), import and register:
 *
 *   import SurveySidebarPanel from '@/../../Modules/SatisfactionSurvey/Resources/js/SurveySidebarPanel';
 *   import { registerSlot } from '@/Components/SlotRenderer';
 *   registerSlot('conversation.sidebar.bottom', SurveySidebarPanel);
 *
 * The inbox's conversation details panel (ConversationSidebar) renders the slot:
 *   <SlotRenderer name="conversation.sidebar.bottom" props={{ survey, conversationStatus: conversation.status }} />
 *
 * ─────────────────────────────────────────────────────────────────────────────
 */
