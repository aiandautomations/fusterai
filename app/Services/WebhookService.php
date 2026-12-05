<?php

namespace App\Services;

use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Thread;
use App\Domains\Customer\Models\Customer;
use App\Domains\Webhook\Jobs\DeliverWebhookJob;
use App\Domains\Webhook\Models\Webhook;
use App\Domains\Webhook\Models\WebhookDelivery;
use App\Enums\ThreadType;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class WebhookService
{
    /** @return Collection<int, Webhook> */
    public function list(int $workspaceId): Collection
    {
        return Webhook::where('workspace_id', $workspaceId)
            ->with(['deliveries' => fn ($q) => $q
                ->select(['id', 'webhook_id', 'event', 'status', 'response_status', 'error', 'attempts', 'delivered_at', 'created_at'])
                ->latest()
                ->limit(10)])
            ->orderBy('created_at')
            ->get()
            ->each->makeVisible('secret');
    }

    public function create(array $validated, int $workspaceId): Webhook
    {
        return Webhook::create([
            ...$validated,
            'workspace_id' => $workspaceId,
            'secret' => 'whsec_'.bin2hex(random_bytes(32)),
        ]);
    }

    public function update(Webhook $webhook, array $validated): void
    {
        $webhook->update($validated);
    }

    public function delete(Webhook $webhook): void
    {
        $webhook->delete();
    }

    public function sendTest(Webhook $webhook): WebhookDelivery
    {
        return $this->queue($webhook, 'ping', [
            'message' => 'This is a test event from FusterAI.',
        ]);
    }

    // ── Model event entry points (registered in AppServiceProvider) ───────────

    public function conversationCreated(Conversation $conversation): void
    {
        $this->dispatch($conversation->workspace_id, 'conversation.created', fn () => [
            'conversation' => $this->conversationData($conversation),
        ]);
    }

    public function conversationUpdated(Conversation $conversation): void
    {
        if ($conversation->wasChanged('status')) {
            $this->dispatch($conversation->workspace_id, 'conversation.status_changed', fn () => [
                'conversation' => $this->conversationData($conversation),
                'previous_status' => $conversation->getRawOriginal('status'),
            ]);
        }

        if ($conversation->wasChanged('assigned_user_id')) {
            $this->dispatch($conversation->workspace_id, 'conversation.assigned', fn () => [
                'conversation' => $this->conversationData($conversation),
                'previous_assignee_id' => $conversation->getRawOriginal('assigned_user_id'),
            ]);
        }
    }

    public function threadCreated(Thread $thread): void
    {
        // A scheduled reply is sent as reply.created when it goes out (see threadUpdated);
        // it may still be cancelled before then.
        if ($thread->type !== ThreadType::Message || $thread->send_at !== null) {
            return;
        }

        $event = match (true) {
            $thread->user_id !== null => 'reply.created',
            $thread->customer_id !== null => 'message.received',
            default => null,
        };

        if (! $event) {
            return;
        }

        // Query instead of using the relation so the thread passed to broadcasts is not changed.
        $conversation = Conversation::find($thread->conversation_id);

        if (! $conversation) {
            return;
        }

        $this->dispatch($conversation->workspace_id, $event, fn () => [
            'conversation' => $this->conversationData($conversation),
            'message' => $this->messageData($thread, $conversation->workspace_id),
        ]);
    }

    /** SendReplyJob clears send_at once a scheduled reply has been sent. */
    public function threadUpdated(Thread $thread): void
    {
        if ($thread->wasChanged('send_at') && $thread->send_at === null && $thread->getRawOriginal('send_at') !== null) {
            $this->threadCreated($thread);
        }
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * Queue a delivery for every active webhook in the workspace subscribed to the event.
     * The payload is only built when at least one webhook wants it. A webhook failure
     * must never break the action that triggered it, so errors are logged, not thrown.
     */
    private function dispatch(int $workspaceId, string $event, \Closure $data): void
    {
        try {
            $webhooks = Webhook::where('workspace_id', $workspaceId)
                ->where('active', true)
                ->whereJsonContains('events', $event)
                ->get();

            if ($webhooks->isEmpty()) {
                return;
            }

            $payload = $data();

            foreach ($webhooks as $webhook) {
                $this->queue($webhook, $event, $payload);
            }
        } catch (\Throwable $e) {
            Log::error("Webhook dispatch failed for [{$event}]: ".$e->getMessage(), [
                'workspace_id' => $workspaceId,
                'exception' => $e,
            ]);
        }
    }

    private function queue(Webhook $webhook, string $event, array $data): WebhookDelivery
    {
        $delivery = $webhook->deliveries()->make(['event' => $event]);
        $delivery->id = $delivery->newUniqueId();

        // The delivery id doubles as the idempotency key receivers can use to drop duplicates.
        $delivery->payload = [
            'id' => $delivery->id,
            'event' => $event,
            'created_at' => now()->toIso8601String(),
            'data' => $data,
        ];
        $delivery->save();

        DeliverWebhookJob::dispatch($delivery);

        return $delivery;
    }

    private function conversationData(Conversation $conversation): array
    {
        // Re-read the row: a just-created model lacks columns filled by database defaults.
        // fresh() returns a new instance, so the caller's model is left untouched.
        $conversation = $conversation->fresh() ?? $conversation;

        $customer = Customer::where('workspace_id', $conversation->workspace_id)
            ->find($conversation->customer_id, ['id', 'name', 'email']);

        $assignee = $conversation->assigned_user_id
            ? User::where('workspace_id', $conversation->workspace_id)
                ->find($conversation->assigned_user_id, ['id', 'name', 'email'])
            : null;

        return [
            'id' => $conversation->id,
            'subject' => $conversation->subject,
            'status' => $conversation->status->value,
            'priority' => $conversation->priority->value,
            'channel' => $conversation->channel_type->value,
            'mailbox_id' => $conversation->mailbox_id,
            'customer' => $customer?->only(['id', 'name', 'email']),
            'assignee' => $assignee?->only(['id', 'name', 'email']),
            'url' => route('conversations.show', $conversation->id),
            'created_at' => $conversation->created_at?->toIso8601String(),
            'updated_at' => $conversation->updated_at?->toIso8601String(),
        ];
    }

    private function messageData(Thread $thread, int $workspaceId): array
    {
        if ($thread->user_id !== null) {
            $user = User::where('workspace_id', $workspaceId)->find($thread->user_id, ['id', 'name', 'email']);
            $author = ['type' => 'agent', ...($user?->only(['id', 'name', 'email']) ?? ['id' => $thread->user_id])];
        } else {
            $customer = Customer::where('workspace_id', $workspaceId)->find($thread->customer_id, ['id', 'name', 'email']);
            $author = ['type' => 'customer', ...($customer?->only(['id', 'name', 'email']) ?? ['id' => $thread->customer_id])];
        }

        return [
            'id' => $thread->id,
            'body' => $thread->body,
            'body_text' => $thread->body_plain ?? trim(html_entity_decode(strip_tags((string) $thread->body), ENT_QUOTES | ENT_HTML5)),
            'source' => $thread->source,
            'author' => $author,
            'send_at' => $thread->send_at?->toIso8601String(),
            'created_at' => $thread->created_at?->toIso8601String(),
        ];
    }
}
