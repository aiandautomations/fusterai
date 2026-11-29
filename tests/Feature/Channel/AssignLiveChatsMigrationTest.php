<?php

use App\Domains\Conversation\Models\Conversation;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Models\Workspace;

// The migration has already run on the test database; run its up() again on fresh data.
function runAssignLiveChatsMigration(): void
{
    (require database_path('migrations/2026_11_29_000001_assign_live_chats_to_chat_mailbox.php'))->up();
}

test('existing chats without a mailbox move into their workspace chat mailbox', function () {
    $workspace = Workspace::factory()->create();
    $customer = Customer::factory()->create(['workspace_id' => $workspace->id]);
    $email = Mailbox::factory()->create(['workspace_id' => $workspace->id, 'channel_type' => 'email']);
    $chatMailbox = Mailbox::factory()->create(['workspace_id' => $workspace->id, 'channel_type' => 'chat', 'active' => true]);

    $attrs = ['workspace_id' => $workspace->id, 'customer_id' => $customer->id];
    $orphanChat = Conversation::factory()->create([...$attrs, 'channel_type' => 'chat', 'mailbox_id' => null]);
    $placedChat = Conversation::factory()->create([...$attrs, 'channel_type' => 'chat', 'mailbox_id' => $email->id]);
    $orphanEmail = Conversation::factory()->create([...$attrs, 'channel_type' => 'email', 'mailbox_id' => null]);

    runAssignLiveChatsMigration();

    expect($orphanChat->fresh()->mailbox_id)->toBe($chatMailbox->id)
        ->and($placedChat->fresh()->mailbox_id)->toBe($email->id)
        ->and($orphanEmail->fresh()->mailbox_id)->toBeNull();
});

test('chats stay without a mailbox in workspaces that have no chat mailbox', function () {
    $workspace = Workspace::factory()->create();
    $other = Workspace::factory()->create();
    Mailbox::factory()->create(['workspace_id' => $other->id, 'channel_type' => 'chat', 'active' => true]);
    $customer = Customer::factory()->create(['workspace_id' => $workspace->id]);
    $chat = Conversation::factory()->create(['workspace_id' => $workspace->id, 'customer_id' => $customer->id, 'channel_type' => 'chat', 'mailbox_id' => null]);

    runAssignLiveChatsMigration();

    expect($chat->fresh()->mailbox_id)->toBeNull();
});

test('a visitor with several chats without a mailbox can all be moved', function () {
    $workspace = Workspace::factory()->create();
    $customer = Customer::factory()->create(['workspace_id' => $workspace->id]);
    $chatMailbox = Mailbox::factory()->create(['workspace_id' => $workspace->id, 'channel_type' => 'chat', 'active' => true]);
    $attrs = ['workspace_id' => $workspace->id, 'customer_id' => $customer->id, 'channel_type' => 'chat', 'channel_id' => 'same-visitor', 'mailbox_id' => null];
    $old = Conversation::factory()->create([...$attrs, 'status' => 'closed']);
    $new = Conversation::factory()->create($attrs);

    runAssignLiveChatsMigration();

    expect($old->fresh()->mailbox_id)->toBe($chatMailbox->id)
        ->and($new->fresh()->mailbox_id)->toBe($chatMailbox->id);
});
