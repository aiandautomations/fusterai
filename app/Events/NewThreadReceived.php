<?php

namespace App\Events;

use App\Domains\Conversation\Models\Thread;
use App\Enums\ThreadType;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NewThreadReceived implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Thread $thread,
    ) {}

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel("conversation.{$this->thread->conversation_id}"),
        ];

        // Visitor widgets are not logged in, so they listen on a public channel named
        // after the visitor's random ID (not the guessable conversation ID).
        // Only real messages reach the visitor; internal notes and activity stay agent-only.
        if ($this->thread->type === ThreadType::Message && $this->thread->source === 'chat' && $this->thread->conversation?->channel_id) {
            $channels[] = new Channel($this->thread->conversation->visitorChannel());
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'thread.created';
    }

    public function broadcastWith(): array
    {
        $this->thread->loadMissing('attachments');

        return [
            'thread' => [
                'id' => $this->thread->id,
                'conversation_id' => $this->thread->conversation_id,
                'user_id' => $this->thread->user_id,
                'customer_id' => $this->thread->customer_id,
                'type' => $this->thread->type,
                'body' => $this->thread->body,
                'source' => $this->thread->source,
                'created_at' => $this->thread->created_at,
                'user' => $this->thread->user?->only(['id', 'name', 'avatar']),
                'customer' => $this->thread->customer?->only(['id', 'name', 'avatar']),
                'attachments' => $this->thread->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'filename' => $a->filename,
                    'mime_type' => $a->mime_type,
                    'size' => $a->size,
                    'url' => $a->url,
                ])->all(),
            ],
        ];
    }
}
