<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inbound replies are matched to conversations by Message-ID: against
 * conversations.channel_id (the customer's original email) and
 * threads.meta->>'message_id' (later emails in the thread). Index both so
 * matching stays fast as the helpdesk grows.
 */
return new class extends Migration
{
    // CREATE INDEX CONCURRENTLY cannot run inside a transaction. Building concurrently
    // avoids locking the threads table (and blocking incoming email) on large installs.
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS threads_meta_message_id_idx ON threads ((meta->>'message_id'))");
        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS conversations_mailbox_id_channel_id_idx ON conversations (mailbox_id, channel_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS threads_meta_message_id_idx');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS conversations_mailbox_id_channel_id_idx');
    }
};
