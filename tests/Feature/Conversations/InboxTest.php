<?php

use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Folder;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Models\ConversationRead;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->agent = agentUser($this->workspace);
    $this->support = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->sales = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);
});

function inboxConversation(object $test, array $attributes = []): Conversation
{
    return Conversation::factory()->create([
        'workspace_id' => $test->workspace->id,
        'mailbox_id' => $test->support->id,
        'customer_id' => $test->customer->id,
        'status' => 'open',
        'last_reply_at' => now(),
        ...$attributes,
    ]);
}

// ── Selected conversation (split view) ───────────────────────────────────────

test('opening a conversation in the inbox marks it as read', function () {
    $conversation = inboxConversation($this, ['assigned_user_id' => $this->agent->id]);

    $this->actingAs($this->agent)
        ->get("/conversations?conversation={$conversation->id}")
        ->assertOk();

    expect(ConversationRead::where('user_id', $this->agent->id)->where('conversation_id', $conversation->id)->exists())->toBeTrue();
});

test('an agent cannot open a conversation from a mailbox they are not assigned to via the inbox', function () {
    $this->agent->mailboxes()->attach($this->support->id);
    $salesConversation = inboxConversation($this, ['mailbox_id' => $this->sales->id]);

    $this->actingAs($this->agent)
        ->get("/conversations?assigned=all&conversation={$salesConversation->id}")
        ->assertForbidden();
});

// ── Assignment default ───────────────────────────────────────────────────────

test('agents see their own queue by default and everything with assigned=all', function () {
    $mine = inboxConversation($this, ['assigned_user_id' => $this->agent->id]);
    $other = inboxConversation($this, ['assigned_user_id' => null]);

    $this->actingAs($this->agent)
        ->get('/conversations')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('conversations.data', fn ($data) => collect($data)->pluck('id')->all() === [$mine->id]));

    $this->actingAs($this->agent)
        ->get('/conversations?assigned=all')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('conversations.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === collect([$mine->id, $other->id])->sort()->values()->all()));
});

test('admins see every conversation by default', function () {
    $admin = adminUser($this->workspace);
    inboxConversation($this, ['assigned_user_id' => $this->agent->id]);
    inboxConversation($this, ['assigned_user_id' => null]);

    $this->actingAs($admin)
        ->get('/conversations')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('conversations.data', 2));
});

// ── Folder filter ────────────────────────────────────────────────────────────

test('the folder filter is returned so it survives further filtering', function () {
    $folder = Folder::create(['workspace_id' => $this->workspace->id, 'name' => 'Escalations', 'color' => '#7c3aed']);

    $this->actingAs($this->agent)
        ->get("/conversations?folder={$folder->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('filters.folder', (string) $folder->id));
});

// ── Counts ───────────────────────────────────────────────────────────────────

test('tab counts follow the active filters', function () {
    inboxConversation($this, ['assigned_user_id' => $this->agent->id]);
    inboxConversation($this, ['assigned_user_id' => null]);
    inboxConversation($this, ['assigned_user_id' => $this->agent->id, 'status' => 'pending']);
    inboxConversation($this, ['assigned_user_id' => $this->agent->id, 'snoozed_until' => now()->addDay()]);

    $this->actingAs($this->agent)
        ->get('/conversations?assigned=me')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tabCounts', ['open' => 1, 'pending' => 1, 'snoozed' => 1]));

    $this->actingAs($this->agent)
        ->get('/conversations?assigned=all')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tabCounts.open', 2));
});

test('sidebar counts leave out mailboxes the agent cannot access', function () {
    $this->agent->mailboxes()->attach($this->support->id);
    inboxConversation($this);
    inboxConversation($this, ['mailbox_id' => $this->sales->id]);

    $this->actingAs($this->agent)
        ->get('/conversations')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('counts.open', 1));
});

// ── Nav permissions ──────────────────────────────────────────────────────────

test('agents are told which admin areas they cannot open', function () {
    $this->actingAs($this->agent)
        ->get('/conversations')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can.manageSettings', false)
            ->where('auth.can.accessReports', false)
            ->where('auth.can.manageKnowledgeBase', false)
            ->where('auth.can.manageAutomation', false));

    $this->actingAs(adminUser($this->workspace))
        ->get('/conversations')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can.manageSettings', true)
            ->where('auth.can.accessReports', true));
});

// ── Live chats in the inbox ──────────────────────────────────────────────────

test('the live chat filter lists only chats the agent can access', function () {
    $chatMailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id, 'channel_type' => 'chat']);
    $this->agent->mailboxes()->attach([$this->support->id, $chatMailbox->id]);
    $chat = inboxConversation($this, ['mailbox_id' => $chatMailbox->id, 'channel_type' => 'chat']);
    inboxConversation($this, ['mailbox_id' => $this->support->id]); // email, filtered out
    inboxConversation($this, ['mailbox_id' => null, 'channel_type' => 'chat']); // no mailbox, not accessible

    $this->actingAs($this->agent)
        ->get('/conversations?assigned=all&channel_type=chat')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.channel_type', 'chat')
            ->where('conversations.data', fn ($data) => collect($data)->pluck('id')->all() === [$chat->id])
            ->where('counts.chats', 1));
});

test('an unknown channel filter is rejected', function () {
    $this->actingAs($this->agent)
        ->get('/conversations?channel_type=carrier-pigeon')
        ->assertSessionHasErrors('channel_type');
});

// ── Permanent conversation links (/conversations/{id}) ───────────────────────

test('a conversation link opens its status tab, and the team list when it is not yours', function () {
    $mine = inboxConversation($this, ['assigned_user_id' => $this->agent->id, 'status' => 'pending']);
    $theirs = inboxConversation($this, ['assigned_user_id' => null, 'status' => 'closed']);
    $snoozed = inboxConversation($this, ['assigned_user_id' => $this->agent->id, 'snoozed_until' => now()->addDay()]);

    $this->actingAs($this->agent)->get("/conversations/{$mine->id}")
        ->assertRedirect("/conversations?conversation={$mine->id}&status=pending");
    $this->actingAs($this->agent)->get("/conversations/{$theirs->id}")
        ->assertRedirect("/conversations?conversation={$theirs->id}&status=closed&assigned=all");
    $this->actingAs($this->agent)->get("/conversations/{$snoozed->id}")
        ->assertRedirect("/conversations?conversation={$snoozed->id}&status=snoozed");
});

test('a conversation link still refuses mailboxes the agent cannot access', function () {
    $this->agent->mailboxes()->attach($this->support->id);
    $sales = inboxConversation($this, ['mailbox_id' => $this->sales->id]);

    $this->actingAs($this->agent)->get("/conversations/{$sales->id}")->assertForbidden();
});

test('creating a conversation opens it in the inbox', function () {
    Queue::fake();

    $response = $this->actingAs($this->agent)->post('/conversations', [
        'mailbox_id' => $this->support->id,
        'customer_id' => $this->customer->id,
        'subject' => 'Inbox redirect check',
        'body' => '<p>Hi</p>',
    ]);

    $id = Conversation::where('subject', 'Inbox redirect check')->value('id');
    $response->assertRedirect("/conversations?conversation={$id}&status=open&assigned=all");
});

test('merging opens the target conversation in the inbox', function () {
    $source = inboxConversation($this);
    $target = inboxConversation($this, ['assigned_user_id' => $this->agent->id]);

    $this->actingAs($this->agent)
        ->post("/conversations/{$source->id}/merge", ['into_id' => $target->id])
        ->assertRedirect("/conversations?conversation={$target->id}&status=open");
});

test('search results link into the inbox', function () {
    inboxConversation($this, ['subject' => 'Searchable invoice question']);

    $this->actingAs($this->agent)
        ->getJson('/search?q=invoice')
        ->assertOk()
        ->assertJsonPath('results.0.url', fn ($url) => str_starts_with($url, '/conversations?conversation='));
});
