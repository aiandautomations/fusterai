<?php

use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Thread;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Domains\Webhook\Jobs\DeliverWebhookJob;
use App\Domains\Webhook\Models\Webhook;
use App\Domains\Webhook\Models\WebhookDelivery;
use App\Enums\ConversationStatus;
use App\Models\Workspace;
use App\Services\ConversationService;
use App\Services\ThreadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->mailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->agent = agentUser($this->workspace);
});

function webhookConversation(object $test): Conversation
{
    return Conversation::factory()->create([
        'workspace_id' => $test->workspace->id,
        'mailbox_id' => $test->mailbox->id,
        'customer_id' => $test->customer->id,
    ]);
}

function deliveriesFor(string $event)
{
    return WebhookDelivery::where('event', $event)->get();
}

// ── Which events fire ──────────────────────────────────────────────────────────

test('creating a conversation queues a conversation.created delivery', function () {
    Queue::fake();
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $conversation = webhookConversation($this);

    $delivery = deliveriesFor('conversation.created')->sole();
    expect($delivery->webhook_id)->toBe($webhook->id)
        ->and($delivery->payload['id'])->toBe($delivery->id)
        ->and($delivery->payload['event'])->toBe('conversation.created')
        ->and($delivery->payload['data']['conversation']['id'])->toBe($conversation->id)
        ->and($delivery->payload['data']['conversation']['status'])->toBe('open')
        ->and($delivery->payload['data']['conversation']['customer']['email'])->toBe($this->customer->email);

    Queue::assertPushedOn('webhooks', DeliverWebhookJob::class, fn ($job) => $job->delivery->is($delivery));
});

test('the payload includes values filled in by database defaults', function () {
    Queue::fake();
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    Conversation::create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
        'customer_id' => $this->customer->id,
        'subject' => 'No status given',
    ]);

    $conversation = deliveriesFor('conversation.created')->sole()->payload['data']['conversation'];
    expect($conversation['status'])->toBe('open')
        ->and($conversation['priority'])->toBe('normal')
        ->and($conversation['channel'])->toBe('email');
});

test('nothing is queued for webhooks of another workspace', function () {
    Queue::fake();
    Webhook::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

    webhookConversation($this);

    expect(WebhookDelivery::count())->toBe(0);
    Queue::assertNotPushed(DeliverWebhookJob::class);
});

test('inactive webhooks and unsubscribed events are skipped', function () {
    Queue::fake();
    Webhook::factory()->inactive()->create(['workspace_id' => $this->workspace->id]);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id, 'events' => ['reply.created']]);

    webhookConversation($this);

    expect(WebhookDelivery::count())->toBe(0);
});

test('each subscribed webhook gets its own delivery', function () {
    Queue::fake();
    Webhook::factory()->count(2)->create(['workspace_id' => $this->workspace->id]);

    webhookConversation($this);

    expect(deliveriesFor('conversation.created'))->toHaveCount(2);
    Queue::assertPushed(DeliverWebhookJob::class, 2);
});

test('a status change queues conversation.status_changed with the previous status', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    app(ConversationService::class)->changeStatus($conversation, ConversationStatus::Closed, $this->agent);

    $data = deliveriesFor('conversation.status_changed')->sole()->payload['data'];
    expect($data['conversation']['status'])->toBe('closed')
        ->and($data['previous_status'])->toBe('open');
});

test('updates that change neither status nor assignee queue nothing', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $conversation->update(['subject' => 'New subject', 'last_reply_at' => now()]);

    expect(WebhookDelivery::count())->toBe(0);
});

test('assigning and unassigning queue conversation.assigned', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $service = app(ConversationService::class);

    $service->assign($conversation, $this->agent->id, $this->agent);
    $service->assign($conversation->fresh(), null, $this->agent);

    [$assigned, $unassigned] = deliveriesFor('conversation.assigned')->sortBy('created_at')->values()->all();
    expect($assigned->payload['data']['conversation']['assignee']['id'])->toBe($this->agent->id)
        ->and($assigned->payload['data']['previous_assignee_id'])->toBeNull()
        ->and($unassigned->payload['data']['conversation']['assignee'])->toBeNull()
        ->and($unassigned->payload['data']['previous_assignee_id'])->toBe($this->agent->id);
});

test('a customer message queues message.received and an agent reply queues reply.created', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    Thread::factory()->create([
        'conversation_id' => $conversation->id,
        'customer_id' => $this->customer->id,
        'body' => '<p>Help &amp; thanks</p>',
        'body_plain' => null,
    ]);
    Thread::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $this->agent->id]);

    $received = deliveriesFor('message.received')->sole()->payload['data']['message'];
    expect($received['author'])->toEqual(['type' => 'customer', 'id' => $this->customer->id, 'name' => $this->customer->name, 'email' => $this->customer->email])
        ->and($received['body_text'])->toBe('Help & thanks');

    $reply = deliveriesFor('reply.created')->sole()->payload['data']['message'];
    expect($reply['author']['type'])->toBe('agent')
        ->and($reply['author']['id'])->toBe($this->agent->id);
});

test('a scheduled reply is sent as reply.created only when it goes out', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $thread = Thread::factory()->create([
        'conversation_id' => $conversation->id,
        'user_id' => $this->agent->id,
        'send_at' => now()->addDay(),
    ]);
    expect(deliveriesFor('reply.created'))->toHaveCount(0);

    // What SendReplyJob does after sending.
    $thread->update(['send_at' => null]);

    expect(deliveriesFor('reply.created')->sole()->payload['data']['message']['id'])->toBe($thread->id);
});

test('a cancelled scheduled reply is never sent', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $thread = Thread::factory()->create([
        'conversation_id' => $conversation->id,
        'user_id' => $this->agent->id,
        'send_at' => now()->addDay(),
    ]);
    app(ThreadService::class)->cancelScheduled($thread);

    expect(WebhookDelivery::count())->toBe(0);
});

test('notes and activity threads queue nothing', function () {
    Queue::fake();
    $conversation = webhookConversation($this);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    Thread::factory()->note()->create(['conversation_id' => $conversation->id, 'user_id' => $this->agent->id]);
    Thread::factory()->create(['conversation_id' => $conversation->id, 'user_id' => $this->agent->id, 'type' => 'activity']);

    expect(WebhookDelivery::count())->toBe(0);
});

test('nothing is sent when the surrounding transaction rolls back', function () {
    // The real sync queue (not Queue::fake) so the after-commit behaviour is exercised.
    Http::fake();
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    try {
        DB::transaction(function () {
            webhookConversation($this);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(WebhookDelivery::count())->toBe(0);
    Http::assertNothingSent();
});

test('a committed change is sent once the transaction commits', function () {
    Http::fake(['*' => Http::response('', 200)]);
    Webhook::factory()->create(['workspace_id' => $this->workspace->id, 'events' => ['conversation.created']]);

    DB::transaction(fn () => webhookConversation($this));

    Http::assertSentCount(1);
    expect(WebhookDelivery::sole()->status)->toBe('success');
});

// ── Delivery job ───────────────────────────────────────────────────────────────

function queuedDelivery(Webhook $webhook, string $event = 'ping'): WebhookDelivery
{
    return $webhook->deliveries()->create([
        'event' => $event,
        'payload' => ['id' => 'abc', 'event' => $event, 'data' => ['message' => 'héllo / world']],
    ]);
}

test('the job posts the payload with a verifiable signature', function () {
    Http::fake(['*' => Http::response('', 204)]);
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $delivery = queuedDelivery($webhook);

    (new DeliverWebhookJob($delivery))->handle();

    Http::assertSent(function ($request) use ($webhook, $delivery) {
        $timestamp = $request->header('X-FusterAI-Timestamp')[0];
        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), $webhook->secret);

        return $request->method() === 'POST'
            && $request->url() === $webhook->url
            && $request->header('Content-Type')[0] === 'application/json'
            && $request->header('X-FusterAI-Delivery')[0] === $delivery->id
            && hash_equals($expected, $request->header('X-FusterAI-Signature')[0])
            && json_decode($request->body(), true) === $delivery->payload;
    });

    $delivery->refresh();
    expect($delivery->status)->toBe('success')
        ->and($delivery->response_status)->toBe(204)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->delivered_at)->not->toBeNull();
});

test('a non-2xx response is recorded and thrown so the queue retries', function () {
    Http::fake(['*' => Http::response('internal secrets here', 500)]);
    $delivery = queuedDelivery(Webhook::factory()->create(['workspace_id' => $this->workspace->id]));

    expect(fn () => (new DeliverWebhookJob($delivery))->handle())->toThrow(RuntimeException::class);

    $delivery->refresh();
    expect($delivery->status)->toBe('pending')
        ->and($delivery->response_status)->toBe(500)
        ->and($delivery->error)->not->toContain('internal secrets');
});

test('redirects are not followed', function () {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin'])]);
    $delivery = queuedDelivery(Webhook::factory()->create(['workspace_id' => $this->workspace->id]));

    expect(fn () => (new DeliverWebhookJob($delivery))->handle())->toThrow(RuntimeException::class);

    Http::assertSentCount(1);
    expect($delivery->fresh()->response_status)->toBe(302);
});

test('the delivery is marked failed once retries run out', function () {
    $delivery = queuedDelivery(Webhook::factory()->create(['workspace_id' => $this->workspace->id]));

    (new DeliverWebhookJob($delivery))->failed(new RuntimeException('boom'));

    expect($delivery->fresh()->status)->toBe('failed');
});

test('a URL that now points at a private address fails without a request', function () {
    Http::fake();
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $webhook->forceFill(['url' => 'http://10.0.0.1/hook'])->saveQuietly();
    $delivery = queuedDelivery($webhook);

    (new DeliverWebhookJob($delivery))->handle();

    Http::assertNothingSent();
    expect($delivery->fresh()->status)->toBe('failed');
});

test('a disabled webhook fails its pending deliveries without a request', function () {
    Http::fake();
    $webhook = Webhook::factory()->inactive()->create(['workspace_id' => $this->workspace->id]);
    $delivery = queuedDelivery($webhook, 'conversation.created');

    (new DeliverWebhookJob($delivery))->handle();

    Http::assertNothingSent();
    expect($delivery->fresh()->status)->toBe('failed');
});

test('delivery logs older than the retention window are pruned', function () {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $old = queuedDelivery($webhook);
    $old->forceFill(['created_at' => now()->subDays(WebhookDelivery::RETENTION_DAYS + 1)])->save();
    $recent = queuedDelivery($webhook);

    $this->artisan('model:prune', ['--model' => [WebhookDelivery::class]])->assertSuccessful();

    expect(WebhookDelivery::find($old->id))->toBeNull()
        ->and(WebhookDelivery::find($recent->id))->not->toBeNull();
});
