<?php

namespace App\Events;

use App\Domains\Conversation\Models\Conversation;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the visitor's chat widget an agent is typing. Sent on the visitor's own
 * channel (named after their random visitor ID), so it cannot be guessed.
 */
class AgentTyping implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly string $agentName,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel($this->conversation->visitorChannel())];
    }

    public function broadcastAs(): string
    {
        return 'agent.typing';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->id,
            'agent_name' => $this->agentName,
        ];
    }
}
