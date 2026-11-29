<?php

use App\Domains\Channel\Jobs\HandleLiveChatMessageJob;
use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Thread;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    Event::fake();
    $this->workspace = Workspace::factory()->create();
});

test('live chat message endpoint requires workspace_id, visitor_id and message', function () {
    $this->postJson('/api/livechat/message', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['workspace_id', 'visitor_id', 'message']);
});

test('valid live chat message dispatches HandleLiveChatMessageJob', function () {
    $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'visitor-abc-123',
        'visitor_name' => 'Jane',
        'message' => 'Hello, I need help',
    ])->assertOk()->assertJson(['status' => 'sent']);

    Queue::assertPushed(HandleLiveChatMessageJob::class);
});

test('visitor email is stored on the customer record', function () {
    Queue::fake([]);

    $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'visitor-email-test',
        'visitor_name' => 'Jane',
        'visitor_email' => 'jane@example.com',
        'message' => 'Hi there',
    ])->assertOk();

    expect(Customer::where('email', 'jane@example.com')->exists())->toBeTrue();
});

test('visitor without email falls back to virtual email', function () {
    Queue::fake([]);

    $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'anon-visitor-99',
        'message' => 'Hi there',
    ])->assertOk();

    expect(Customer::where('email', 'visitor_anon-visitor-99@livechat.local')->exists())->toBeTrue();
});

test('live chat agent console requires auth', function () {
    $this->get('/live-chat')->assertRedirect('/login');
});

test('the old live chat page opens the inbox filtered to open chats', function () {
    $user = agentUser($this->workspace);

    $this->actingAs($user)
        ->get('/live-chat')
        ->assertRedirect('/conversations?channel_type=chat&status=open&assigned=all');
});

test('HandleLiveChatMessageJob creates a thread on the conversation', function () {
    Queue::fake([]);

    $customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'customer_id' => $customer->id,
        'channel_type' => 'chat',
    ]);

    $job = new HandleLiveChatMessageJob($conversation, $customer, 'My order is late');
    $job->handle();

    expect(Thread::where('conversation_id', $conversation->id)->exists())->toBeTrue();
});

test('messages endpoint returns threads for a visitor conversation', function () {
    Queue::fake([]);

    $customer = Customer::factory()->create([
        'workspace_id' => $this->workspace->id,
        'email' => 'visitor_msg-test-visitor@livechat.local',
    ]);
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'customer_id' => $customer->id,
        'channel_type' => 'chat',
        'channel_id' => 'msg-test-visitor',
    ]);
    $conversation->threads()->create([
        'customer_id' => $customer->id,
        'type' => 'message',
        'body' => 'Hello agent',
        'source' => 'chat',
    ]);

    $this->getJson('/api/livechat/messages?'.http_build_query([
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'msg-test-visitor',
        'conversation_id' => $conversation->id,
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'threads');
});

test('messages endpoint returns empty threads for unknown visitor', function () {
    $this->getJson('/api/livechat/messages?'.http_build_query([
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'unknown-xyz',
        'conversation_id' => 999,
    ]))
        ->assertOk()
        ->assertJson(['threads' => []]);
});

test('subsequent messages from same visitor append threads to the same conversation', function () {
    Queue::fake([]);

    $customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'customer_id' => $customer->id,
        'channel_type' => 'chat',
    ]);

    (new HandleLiveChatMessageJob($conversation, $customer, 'First message'))->handle();
    (new HandleLiveChatMessageJob($conversation, $customer, 'Second message'))->handle();

    expect(Conversation::where('workspace_id', $this->workspace->id)->count())->toBe(1);
    expect(Thread::where('conversation_id', $conversation->id)->count())->toBe(2);
});

test('visitor who gave an email can reload their chat history', function () {
    Queue::fake([]);

    $conversationId = $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'a7d1c2e3-visitor',
        'visitor_name' => 'Ann',
        'visitor_email' => 'ann@example.com',
        'message' => 'Hi',
    ])->json('conversation_id');
    Thread::factory()->create(['conversation_id' => $conversationId, 'source' => 'chat', 'body' => 'Hi']);

    // Same query string the widget sends (widget.js loadHistory)
    $this->getJson('/api/livechat/messages?'.http_build_query([
        'workspace_id' => $this->workspace->id,
        'conversation_id' => $conversationId,
        'visitor_id' => 'a7d1c2e3-visitor',
    ]))->assertOk()->assertJsonCount(1, 'threads');
});

test('another visitor cannot read a chat by guessing its conversation ID', function () {
    Queue::fake([]);

    $conversationId = $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'owner-visitor',
        'message' => 'Private question',
    ])->json('conversation_id');

    $this->getJson('/api/livechat/messages?'.http_build_query([
        'workspace_id' => $this->workspace->id,
        'conversation_id' => $conversationId,
        'visitor_id' => 'attacker-visitor',
    ]))->assertOk()->assertJson(['threads' => []]);
});

test('entering someone else\'s email does not join their open chat', function () {
    Queue::fake([]);

    $first = $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'real-ann',
        'visitor_email' => 'ann@example.com',
        'message' => 'My account question',
    ])->json('conversation_id');

    $second = $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'someone-else',
        'visitor_email' => 'ann@example.com',
        'message' => 'Pretending to be Ann',
    ])->json('conversation_id');

    expect($second)->not->toBe($first);
});

test('visitor message brings a snoozed chat back to the inbox', function () {
    Queue::fake([]);

    $customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'customer_id' => $customer->id,
        'channel_type' => 'chat',
        'snoozed_until' => now()->addDay(),
    ]);

    (new HandleLiveChatMessageJob($conversation, $customer, 'Are you there?'))->handle();

    expect($conversation->fresh()->snoozed_until)->toBeNull();
});

test('new widget chats go into the workspace chat mailbox', function () {
    Queue::fake([]);
    Mailbox::factory()->create(['workspace_id' => $this->workspace->id, 'channel_type' => 'email']);
    $chatMailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id, 'channel_type' => 'chat', 'active' => true]);

    $id = $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'visitor-mailbox-1',
        'message' => 'Hi',
    ])->assertOk()->json('conversation_id');

    expect(Conversation::find($id)->mailbox_id)->toBe($chatMailbox->id);
});

test('widget chats have no mailbox when the workspace has no chat mailbox', function () {
    Queue::fake([]);
    Mailbox::factory()->create(['workspace_id' => $this->workspace->id, 'channel_type' => 'chat', 'active' => false]);

    $id = $this->postJson('/api/livechat/message', [
        'workspace_id' => $this->workspace->id,
        'visitor_id' => 'visitor-mailbox-2',
        'message' => 'Hi',
    ])->assertOk()->json('conversation_id');

    expect(Conversation::find($id)->mailbox_id)->toBeNull();
});

test('a returning visitor can start a new chat after their previous one was closed', function () {
    Queue::fake([]);
    Mailbox::factory()->create(['workspace_id' => $this->workspace->id, 'channel_type' => 'chat', 'active' => true]);
    $payload = ['workspace_id' => $this->workspace->id, 'visitor_id' => 'returning-visitor', 'message' => 'Hi'];

    $first = $this->postJson('/api/livechat/message', $payload)->assertOk()->json('conversation_id');
    Conversation::find($first)->update(['status' => 'closed']);
    $second = $this->postJson('/api/livechat/message', $payload)->assertOk()->json('conversation_id');

    expect($second)->not->toBe($first);
    expect(Conversation::find($second)->mailbox_id)->toBe(Conversation::find($first)->mailbox_id);
});

test('one inbound email still cannot create two conversations in a mailbox', function () {
    $mailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id, 'channel_type' => 'email']);
    $customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);
    $attrs = ['workspace_id' => $this->workspace->id, 'mailbox_id' => $mailbox->id, 'customer_id' => $customer->id, 'channel_type' => 'email', 'channel_id' => '<same-message-id@example.com>'];

    Conversation::factory()->create($attrs);

    expect(fn () => Conversation::factory()->create($attrs))->toThrow(UniqueConstraintViolationException::class);
});

test('a visitor writing to a pending chat continues it and brings it back to open', function () {
    Queue::fake([]);
    Event::fake();
    $payload = ['workspace_id' => $this->workspace->id, 'visitor_id' => 'pending-visitor', 'message' => 'Hi'];

    $first = $this->postJson('/api/livechat/message', $payload)->assertOk()->json('conversation_id');
    $conversation = Conversation::find($first);
    $conversation->update(['status' => 'pending']);

    $second = $this->postJson('/api/livechat/message', [...$payload, 'message' => 'Here is the info you asked for'])
        ->assertOk()->json('conversation_id');
    (new HandleLiveChatMessageJob($conversation, $conversation->customer, 'Here is the info you asked for'))->handle();

    expect($second)->toBe($first);
    expect($conversation->fresh()->status->value)->toBe('open');
});
