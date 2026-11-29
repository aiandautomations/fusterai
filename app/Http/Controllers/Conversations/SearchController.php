<?php

namespace App\Http\Controllers\Conversations;

use App\Domains\Conversation\Models\Conversation;
use App\Http\Controllers\Controller;
use App\Services\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __construct(private ConversationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = $request->get('q', '');

        if (strlen($query) < 2) {
            return response()->json(['results' => []]);
        }

        $mailboxIds = $request->user()->restrictedMailboxIds();

        $results = Conversation::search($query)
            ->where('workspace_id', $request->user()->workspace_id)
            ->when($mailboxIds !== null, fn ($search) => $search->whereIn('mailbox_id', $mailboxIds))
            ->take(10)
            ->get()
            ->load(['customer', 'mailbox']);

        return response()->json([
            'results' => $results->map(fn ($c) => [
                'id' => $c->id,
                'subject' => $c->subject,
                'status' => $c->status,
                'customer' => $c->customer?->name,
                'mailbox' => $c->mailbox?->name,
                'url' => $this->service->inboxUrl($c, $request->user()),
            ]),
        ]);
    }
}
