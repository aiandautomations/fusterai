<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * conversations_mailbox_channel_unique stops one inbound email (same Message-ID) from creating
 * two conversations. Live chats reuse channel_id on purpose (it is the visitor's ID, and a
 * visitor can have many chats over time), so they must not be covered once chats have a
 * mailbox — otherwise a returning visitor cannot start a new chat.
 *
 * The partial index is built before the old one is dropped, so email dedupe never lapses.
 * Must run before 2026_11_29_000001 (which gives chats a mailbox).
 */
return new class extends Migration
{
    // CREATE INDEX CONCURRENTLY cannot run inside a transaction.
    public $withinTransaction = false;

    public function up(): void
    {
        // A failed concurrent build leaves an INVALID index behind; IF NOT EXISTS would then
        // skip the build and the old constraint would be dropped with nothing replacing it.
        // Drop any leftover first so a retry always builds a valid index.
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS conversations_mailbox_channel_unique_non_chat');
        DB::statement("CREATE UNIQUE INDEX CONCURRENTLY conversations_mailbox_channel_unique_non_chat ON conversations (mailbox_id, channel_id) WHERE channel_type <> 'chat'");
        // Created with ->unique(), which Postgres stores as a table constraint.
        DB::statement('ALTER TABLE conversations DROP CONSTRAINT IF EXISTS conversations_mailbox_channel_unique');
    }

    // Restoring the full index fails if a visitor already has several chats in one mailbox.
    public function down(): void
    {
        DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_mailbox_channel_unique UNIQUE (mailbox_id, channel_id)');
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS conversations_mailbox_channel_unique_non_chat');
    }
};
