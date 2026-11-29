import { cn } from '@/lib/utils';

/**
 * A 1–5 CSAT score. Matches the customer's thank-you page and SurveyResponse::isPositive():
 * 4–5 satisfied, 3 neutral, 1–2 dissatisfied.
 */
function csatLabel(rating: number): { label: string; className: string } {
    if (rating >= 4) return { label: 'Satisfied', className: 'text-emerald-600 dark:text-emerald-400' };
    if (rating === 3) return { label: 'Neutral', className: 'text-amber-600 dark:text-amber-400' };
    return { label: 'Dissatisfied', className: 'text-destructive' };
}

export default function CsatRating({ rating: raw, className }: { rating: number; className?: string }) {
    // Validated as 1–5 on submit; clamp anyway so a bad row can never break the page.
    const rating = Math.min(5, Math.max(1, Math.round(raw)));
    const { label, className: tone } = csatLabel(rating);

    return (
        <span className={cn('inline-flex items-center gap-1.5', tone, className)} title={`${rating} out of 5`}>
            <span aria-hidden className="tracking-tight">
                {'★'.repeat(rating)}
                <span className="opacity-30">{'★'.repeat(5 - rating)}</span>
            </span>
            <span className="font-semibold tabular-nums">{rating}/5</span>
            <span className="text-xs font-medium">{label}</span>
        </span>
    );
}
