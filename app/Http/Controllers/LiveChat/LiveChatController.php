<?php

namespace App\Http\Controllers\LiveChat;

use App\Domains\Conversation\Models\Conversation;
use App\Events\AgentTyping;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LiveChatController extends Controller
{
    /**
     * Live chats are handled in the inbox; this keeps the old /live-chat address working
     * by opening the inbox filtered to open chats.
     */
    public function index(): RedirectResponse
    {
        return redirect()->route('conversations.index', ['channel_type' => 'chat', 'status' => 'open', 'assigned' => 'all']);
    }

    public function typing(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        broadcast(new AgentTyping($conversation, $request->user()->name))->toOthers();

        return response()->json(['ok' => true]);
    }
}
