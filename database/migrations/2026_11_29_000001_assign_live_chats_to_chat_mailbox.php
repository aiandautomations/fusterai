<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Widget chats used to be stored without a mailbox, so mailbox access rules hid them from
 * restricted agents. Move them into their workspace's chat mailbox (first active chat
 * mailbox), matching what LiveChatService::chatMailboxId() now does for new chats.
 * Workspaces without a chat mailbox are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        $chatMailboxes = DB::table('mailboxes')
            ->where('channel_type', 'chat')
            ->where('active', true)
            ->orderBy('id')
            ->get(['id', 'workspace_id'])
            ->unique('workspace_id');

        foreach ($chatMailboxes as $mailbox) {
            DB::table('conversations')
                ->where('workspace_id', $mailbox->workspace_id)
                ->where('channel_type', 'chat')
                ->whereNull('mailbox_id')
                ->update(['mailbox_id' => $mailbox->id]);
        }
    }

    // Irreversible: which chats had no mailbox is not recorded, and moving them back
    // would only hide them from restricted agents again.
    public function down(): void {}
};
