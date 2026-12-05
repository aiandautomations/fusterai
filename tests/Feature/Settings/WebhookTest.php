<?php

use App\Domains\Webhook\Models\Webhook;
use App\Domains\Webhook\Models\WebhookDelivery;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->admin = adminUser($this->workspace);
});

function webhookPayload(array $overrides = []): array
{
    return [
        'url' => 'https://93.184.216.34/hooks/fusterai',
        'events' => ['conversation.created', 'message.received'],
        'active' => true,
        ...$overrides,
    ];
}

// ── Access ─────────────────────────────────────────────────────────────────────

test('admin can view the webhooks settings page', function () {
    Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin)
        ->get('/settings/webhooks')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Webhooks')
            ->has('webhooks', 1)
            ->has('webhooks.0.secret')
            ->has('events'));
});

test('webhooks page only lists the current workspace webhooks', function () {
    Webhook::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

    $this->actingAs($this->admin)
        ->get('/settings/webhooks')
        ->assertInertia(fn ($page) => $page->has('webhooks', 0));
});

test('agents and managers cannot view or create webhooks', function (string $role) {
    $user = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => $role]);

    $this->actingAs($user)->get('/settings/webhooks')->assertForbidden();
    $this->actingAs($user)->post('/settings/webhooks', webhookPayload())->assertForbidden();

    expect(Webhook::count())->toBe(0);
})->with(['agent', 'manager']);

// ── Create ─────────────────────────────────────────────────────────────────────

test('admin can create a webhook with a generated, encrypted secret', function () {
    $this->actingAs($this->admin)
        ->post('/settings/webhooks', webhookPayload())
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $webhook = Webhook::sole();
    expect($webhook->workspace_id)->toBe($this->workspace->id)
        ->and($webhook->events)->toBe(['conversation.created', 'message.received'])
        ->and($webhook->secret)->toStartWith('whsec_');

    $raw = DB::table('webhooks')->where('id', $webhook->id)->value('secret');
    expect($raw)->not->toContain($webhook->secret);
});

test('workspace_id in the request is ignored', function () {
    $other = Workspace::factory()->create();

    $this->actingAs($this->admin)
        ->post('/settings/webhooks', webhookPayload(['workspace_id' => $other->id]))
        ->assertRedirect();

    expect(Webhook::sole()->workspace_id)->toBe($this->workspace->id);
});

test('webhook URLs pointing at private or internal addresses are rejected', function (string $url) {
    $this->actingAs($this->admin)
        ->post('/settings/webhooks', webhookPayload(['url' => $url]))
        ->assertSessionHasErrors('url');

    expect(Webhook::count())->toBe(0);
})->with([
    'http://127.0.0.1/hook',
    'http://localhost/hook',
    'http://10.0.0.5/hook',
    'http://192.168.1.10/hook',
    'http://169.254.169.254/latest/meta-data',
    'ftp://93.184.216.34/hook',
    'not-a-url',
]);

test('unknown or missing events are rejected', function (array $events) {
    $this->actingAs($this->admin)
        ->post('/settings/webhooks', webhookPayload(['events' => $events]))
        ->assertSessionHasErrors();

    expect(Webhook::count())->toBe(0);
})->with([
    'empty' => [[]],
    'unknown' => [['conversation.deleted']],
    'ping is not subscribable' => [['ping']],
]);

test('a workspace cannot exceed the webhook limit', function () {
    Webhook::factory()->count(Webhook::MAX_PER_WORKSPACE)->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin)
        ->post('/settings/webhooks', webhookPayload())
        ->assertSessionHasErrors('url');

    expect(Webhook::where('workspace_id', $this->workspace->id)->count())->toBe(Webhook::MAX_PER_WORKSPACE);
});

// ── Update / delete ────────────────────────────────────────────────────────────

test('admin can update a webhook without changing its secret', function () {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $secret = $webhook->secret;

    $this->actingAs($this->admin)
        ->patch("/settings/webhooks/{$webhook->id}", webhookPayload(['events' => ['reply.created'], 'active' => false]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $webhook->refresh();
    expect($webhook->events)->toBe(['reply.created'])
        ->and($webhook->active)->toBeFalse()
        ->and($webhook->secret)->toBe($secret);
});

test('admin can delete a webhook and its delivery log', function () {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $webhook->deliveries()->create(['event' => 'ping', 'payload' => []]);

    $this->actingAs($this->admin)
        ->delete("/settings/webhooks/{$webhook->id}")
        ->assertRedirect();

    expect(Webhook::count())->toBe(0)
        ->and(WebhookDelivery::count())->toBe(0);
});

test('a webhook whose host no longer resolves can still be disabled', function () {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);
    $webhook->forceFill(['url' => 'https://host.invalid/hook'])->saveQuietly();

    $this->actingAs($this->admin)
        ->patch("/settings/webhooks/{$webhook->id}", webhookPayload(['url' => 'https://host.invalid/hook', 'active' => false]))
        ->assertSessionHasNoErrors();

    expect($webhook->fresh()->active)->toBeFalse();
});

test('changing a webhook to a private URL is rejected', function () {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin)
        ->patch("/settings/webhooks/{$webhook->id}", webhookPayload(['url' => 'http://127.0.0.1/hook']))
        ->assertSessionHasErrors('url');

    expect($webhook->fresh()->url)->toBe('https://93.184.216.34/hooks/fusterai');
});

test('a non-string URL is a validation error, not a server error', function () {
    $this->actingAs($this->admin)
        ->post('/settings/webhooks', webhookPayload(['url' => ['x']]))
        ->assertSessionHasErrors('url');
});

test('admins cannot touch another workspace webhook', function (string $role) {
    $user = User::factory()->create(['workspace_id' => $this->workspace->id, 'role' => $role]);
    $foreign = Webhook::factory()->create(['workspace_id' => Workspace::factory()->create()->id]);

    $this->actingAs($user)
        ->patch("/settings/webhooks/{$foreign->id}", webhookPayload(['url' => 'https://93.184.216.35/stolen']))
        ->assertForbidden();
    $this->actingAs($user)->post("/settings/webhooks/{$foreign->id}/test")->assertForbidden();
    $this->actingAs($user)->delete("/settings/webhooks/{$foreign->id}")->assertForbidden();

    expect($foreign->fresh()->url)->toBe('https://93.184.216.34/hooks/fusterai')
        ->and(WebhookDelivery::count())->toBe(0);
})->with(['admin', 'super_admin']);

// ── Test event ─────────────────────────────────────────────────────────────────

test('admin can send a test ping', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    $webhook = Webhook::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin)
        ->post("/settings/webhooks/{$webhook->id}/test")
        ->assertRedirect();

    $delivery = WebhookDelivery::sole();
    expect($delivery->event)->toBe('ping')
        ->and($delivery->status)->toBe('success')
        ->and($delivery->response_status)->toBe(200);

    Http::assertSent(fn ($request) => $request->url() === $webhook->url
        && $request->header('X-FusterAI-Event')[0] === 'ping');
});

test('a test ping is sent even while the webhook is disabled', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    $webhook = Webhook::factory()->inactive()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin)->post("/settings/webhooks/{$webhook->id}/test");

    Http::assertSentCount(1);
    expect(WebhookDelivery::sole()->status)->toBe('success');
});
