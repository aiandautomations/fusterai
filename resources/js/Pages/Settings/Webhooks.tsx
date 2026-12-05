import React, { useId, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';
import { CheckIcon, CopyIcon, EyeIcon, EyeOffIcon, PencilIcon, SendIcon, TrashIcon, WebhookIcon } from 'lucide-react';

interface Delivery {
    id: string;
    event: string;
    status: 'pending' | 'success' | 'failed';
    response_status: number | null;
    error: string | null;
    attempts: number;
    created_at: string;
}

interface Webhook {
    id: number;
    url: string;
    secret: string;
    events: string[];
    active: boolean;
    deliveries: Delivery[];
}

interface Props {
    webhooks: Webhook[];
    events: Record<string, string>;
}

interface FormData {
    url: string;
    events: string[];
    active: boolean;
}

function formatDateTime(d: string) {
    return new Date(d).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
}

const statusVariant = { success: 'success', failed: 'destructive', pending: 'secondary' } as const;

function WebhookForm({
    initial,
    events,
    submitLabel,
    onSubmit,
    onCancel,
}: {
    initial: FormData;
    events: Record<string, string>;
    submitLabel: string;
    onSubmit: (form: ReturnType<typeof useForm<FormData>>) => void;
    onCancel?: () => void;
}) {
    const form = useForm<FormData>(initial);
    const urlId = useId();

    function toggleEvent(event: string, checked: boolean) {
        form.setData('events', checked ? [...form.data.events, event] : form.data.events.filter((e) => e !== event));
    }

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                onSubmit(form);
            }}
            className="space-y-4"
        >
            <div className="space-y-1.5">
                <Label htmlFor={urlId} className="text-xs text-muted-foreground">
                    Endpoint URL
                </Label>
                <Input
                    id={urlId}
                    type="url"
                    placeholder="https://example.com/webhooks/fusterai"
                    value={form.data.url}
                    onChange={(e) => form.setData('url', e.target.value)}
                    required
                />
                {form.errors.url && <p className="text-xs text-destructive">{form.errors.url}</p>}
            </div>

            <div className="space-y-2">
                <Label className="text-xs text-muted-foreground">Events</Label>
                <div className="grid gap-2 sm:grid-cols-2">
                    {Object.entries(events).map(([value, label]) => (
                        <label key={value} className="flex items-start gap-2 text-sm cursor-pointer">
                            <Checkbox
                                className="mt-0.5"
                                checked={form.data.events.includes(value)}
                                onCheckedChange={(checked) => toggleEvent(value, checked === true)}
                            />
                            <span>
                                {label}
                                <span className="block text-xs text-muted-foreground font-mono">{value}</span>
                            </span>
                        </label>
                    ))}
                </div>
                {(form.errors.events || form.errors['events.0']) && (
                    <p className="text-xs text-destructive">{form.errors.events ?? form.errors['events.0']}</p>
                )}
            </div>

            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing || form.data.events.length === 0}>
                    {submitLabel}
                </Button>
                {onCancel && (
                    <Button type="button" size="sm" variant="ghost" onClick={onCancel}>
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}

function SecretField({ secret }: { secret: string }) {
    const [visible, setVisible] = useState(false);
    const [copied, setCopied] = useState(false);

    function copy() {
        navigator.clipboard.writeText(secret);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    }

    return (
        <div className="flex items-center gap-2">
            <code className="flex-1 min-w-0 truncate rounded-lg bg-muted px-3 py-1.5 text-xs font-mono">
                {visible ? secret : 'whsec_' + '•'.repeat(24)}
            </code>
            <Button size="sm" variant="outline" className="h-8 w-8 p-0 shrink-0" onClick={() => setVisible(!visible)} title="Show secret">
                {visible ? <EyeOffIcon className="h-3.5 w-3.5" /> : <EyeIcon className="h-3.5 w-3.5" />}
            </Button>
            <Button size="sm" variant="outline" className="h-8 w-8 p-0 shrink-0" onClick={copy} title="Copy secret">
                {copied ? <CheckIcon className="h-3.5 w-3.5 text-success" /> : <CopyIcon className="h-3.5 w-3.5" />}
            </Button>
        </div>
    );
}

function WebhookCard({ webhook, events }: { webhook: Webhook; events: Record<string, string> }) {
    const [editing, setEditing] = useState(false);

    function setActive(active: boolean) {
        router.patch(`/settings/webhooks/${webhook.id}`, { url: webhook.url, events: webhook.events, active }, { preserveScroll: true });
    }

    function destroy() {
        if (!confirm('Delete this webhook? Its delivery log is deleted too.')) return;
        router.delete(`/settings/webhooks/${webhook.id}`, { preserveScroll: true });
    }

    return (
        <div className="rounded-xl border border-border bg-card overflow-hidden">
            <div className="flex items-center gap-3 px-5 py-4">
                <WebhookIcon className="h-4 w-4 text-muted-foreground shrink-0" />
                <p className="flex-1 min-w-0 truncate text-sm font-medium font-mono">{webhook.url}</p>
                <Switch checked={webhook.active} onCheckedChange={setActive} title={webhook.active ? 'Active' : 'Disabled'} />
                <Button
                    size="sm"
                    variant="ghost"
                    className="h-8"
                    onClick={() => router.post(`/settings/webhooks/${webhook.id}/test`, {}, { preserveScroll: true })}
                >
                    <SendIcon className="h-3.5 w-3.5 mr-1.5" />
                    Test
                </Button>
                <Button size="sm" variant="ghost" className="h-8 w-8 p-0" onClick={() => setEditing(!editing)} title="Edit">
                    <PencilIcon className="h-3.5 w-3.5" />
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    className="h-8 w-8 p-0 text-destructive hover:text-destructive hover:bg-destructive/10"
                    onClick={destroy}
                    title="Delete"
                >
                    <TrashIcon className="h-3.5 w-3.5" />
                </Button>
            </div>

            <div className="px-5 pb-4 space-y-4">
                {editing ? (
                    <WebhookForm
                        initial={{ url: webhook.url, events: webhook.events, active: webhook.active }}
                        events={events}
                        submitLabel="Save"
                        onSubmit={(form) =>
                            form.patch(`/settings/webhooks/${webhook.id}`, { preserveScroll: true, onSuccess: () => setEditing(false) })
                        }
                        onCancel={() => setEditing(false)}
                    />
                ) : (
                    <div className="flex flex-wrap gap-1.5">
                        {webhook.events.map((event) => (
                            <Badge key={event} variant="outline" className="font-mono">
                                {event}
                            </Badge>
                        ))}
                    </div>
                )}

                <div className="space-y-1.5">
                    <Label className="text-xs text-muted-foreground">Signing secret</Label>
                    <SecretField secret={webhook.secret} />
                </div>

                <div className="space-y-1.5">
                    <Label className="text-xs text-muted-foreground">Recent deliveries</Label>
                    {webhook.deliveries.length === 0 ? (
                        <p className="text-xs text-muted-foreground">No deliveries yet. Send a test event to check your endpoint.</p>
                    ) : (
                        <ul className="divide-y rounded-lg border border-border">
                            {webhook.deliveries.map((delivery) => (
                                <li key={delivery.id} className="flex items-center gap-3 px-3 py-2 text-xs">
                                    <Badge variant={statusVariant[delivery.status]}>{delivery.status}</Badge>
                                    <span className="font-mono">{delivery.event}</span>
                                    <span className="flex-1 min-w-0 truncate text-muted-foreground" title={delivery.error ?? undefined}>
                                        {delivery.response_status ? `HTTP ${delivery.response_status}` : ''}
                                        {delivery.error && delivery.status !== 'success' ? ` · ${delivery.error}` : ''}
                                    </span>
                                    {delivery.attempts > 1 && <span className="text-muted-foreground">{delivery.attempts} attempts</span>}
                                    <span className="text-muted-foreground tabular-nums shrink-0">
                                        {formatDateTime(delivery.created_at)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
        </div>
    );
}

export default function Webhooks({ webhooks, events }: Props) {
    return (
        <AppLayout title="Webhooks">
            <div className="w-full max-w-3xl px-6 py-8 mx-auto space-y-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Webhooks</h1>
                    <p className="text-sm text-muted-foreground mt-1">
                        Send conversation events to your own systems, Zapier, n8n or Make. Each request is signed with the webhook's secret
                        so you can check it came from FusterAI. Each delivery is tried up to 5 times.
                    </p>
                </div>

                <section className="rounded-xl border border-border bg-card p-5 space-y-4">
                    <h2 className="text-sm font-semibold">New webhook</h2>
                    <WebhookForm
                        initial={{ url: '', events: [], active: true }}
                        events={events}
                        submitLabel="Create webhook"
                        onSubmit={(form) => form.post('/settings/webhooks', { preserveScroll: true, onSuccess: () => form.reset() })}
                    />
                </section>

                <section className="space-y-3">
                    {webhooks.length === 0 ? (
                        <p className="text-sm text-muted-foreground text-center py-8">No webhooks yet.</p>
                    ) : (
                        webhooks.map((webhook) => <WebhookCard key={webhook.id} webhook={webhook} events={events} />)
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
