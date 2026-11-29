<?php

namespace App\Services;

use App\Domains\Channel\Jobs\HandleLiveChatMessageJob;
use App\Domains\Conversation\Models\Conversation;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Enums\ChannelType;
use App\Enums\ConversationStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LiveChatService
{
    /**
     * Resolve (or create) the customer and their open chat conversation,
     * then dispatch the message job. Returns the conversation ID so the
     * widget can subscribe to the real-time channel immediately.
     *
     * @return array{status: string, conversation_id: int}
     */
    public function store(array $validated): array
    {
        $email = ! empty($validated['visitor_email'])
            ? $validated['visitor_email']
            : "visitor_{$validated['visitor_id']}@livechat.local";

        $customer = Customer::firstOrCreate(
            ['workspace_id' => $validated['workspace_id'], 'email' => $email],
            ['name' => $validated['visitor_name'] ?? 'Visitor'],
        );

        $conversation = DB::transaction(function () use ($validated, $customer) {
            // A chat belongs to the visitor's browser (visitor_id), not just to an email
            // address — typing someone else's email must not join their open chat.
            $existing = Conversation::where('workspace_id', $validated['workspace_id'])
                ->where('customer_id', $customer->id)
                ->where('channel_type', ChannelType::Chat)
                ->where('channel_id', $validated['visitor_id'])
                // Pending means "waiting for the visitor" — their next message continues that chat.
                ->whereIn('status', [ConversationStatus::Open, ConversationStatus::Pending])
                ->latest()
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return Conversation::create([
                'workspace_id' => $validated['workspace_id'],
                // Chats live in the workspace's chat mailbox so mailbox access rules apply to them.
                'mailbox_id' => $this->chatMailboxId($validated['workspace_id']),
                'customer_id' => $customer->id,
                'subject' => 'Live chat with '.($validated['visitor_name'] ?? 'Visitor'),
                'status' => ConversationStatus::Open,
                'channel_type' => ChannelType::Chat,
                'channel_id' => $validated['visitor_id'],
                'last_reply_at' => now(),
            ]);
        });

        HandleLiveChatMessageJob::dispatch(
            $conversation,
            $customer,
            $validated['message'],
        )->onQueue('default');

        return [
            'status' => 'sent',
            'conversation_id' => $conversation->id,
        ];
    }

    /** The workspace's live chat mailbox (first active chat mailbox), or null when there is none. */
    public function chatMailboxId(int $workspaceId): ?int
    {
        return Mailbox::where('workspace_id', $workspaceId)
            ->where('channel_type', ChannelType::Chat)
            ->where('active', true)
            ->orderBy('id')
            ->value('id');
    }

    /**
     * The visitor's chat conversation. The visitor_id (a random UUID kept in the visitor's
     * browser) is the proof of ownership, whether or not they gave an email address.
     */
    public function findVisitorConversation(string $visitorId, int $conversationId, int $workspaceId): ?Conversation
    {
        return Conversation::where('id', $conversationId)
            ->where('workspace_id', $workspaceId)
            ->where('channel_type', ChannelType::Chat)
            ->where('channel_id', $visitorId)
            ->first();
    }

    /**
     * Fetch message threads for a visitor's conversation.
     */
    public function messages(string $visitorId, int $conversationId, int $workspaceId): Collection
    {
        $conversation = $this->findVisitorConversation($visitorId, $conversationId, $workspaceId);

        if (! $conversation) {
            return collect();
        }

        return $conversation->threads()
            ->with(['user:id,name,avatar', 'customer:id,name'])
            ->where('type', 'message')
            ->orderBy('created_at')
            ->get(['id', 'user_id', 'customer_id', 'body', 'created_at']);
    }
}
