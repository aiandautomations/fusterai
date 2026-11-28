<?php

use App\Domains\Conversation\Jobs\ProcessInboundEmailJob;
use App\Domains\Conversation\Jobs\SendAutoReplyJob;
use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Thread;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Models\Workspace;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();

    $this->workspace = Workspace::factory()->create();
    $this->mailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $this->customer = Customer::factory()->create([
        'workspace_id' => $this->workspace->id,
    ]);
});

// ── Base email payload ────────────────────────────────────────────────────────

function baseEmailData(array $overrides = []): array
{
    return array_merge([
        'message_id' => '<msg-'.uniqid().'@mail.example.com>',
        'subject' => 'Help needed',
        'from_email' => 'customer@example.com',
        'from_name' => 'A Customer',
        'body_html' => '<p>Hello, I need help.</p>',
        'body_text' => 'Hello, I need help.',
        'in_reply_to' => '',
        'references' => '',
        'attachments' => [],
        'cc' => [],
        'headers' => [
            'auto_submitted' => '',
            'x_auto_response_suppress' => '',
            'precedence' => '',
            'x_fusterai_auto_reply' => '',
        ],
    ], $overrides);
}

// ── Normal processing ─────────────────────────────────────────────────────────

test('normal email creates a conversation and thread', function () {
    $data = baseEmailData(['from_email' => $this->customer->email]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
    expect(Thread::whereHas('conversation', fn ($q) => $q->where('mailbox_id', $this->mailbox->id))->count())->toBe(1);
});

// ── OOO / auto-reply loop prevention ─────────────────────────────────────────

test('email with Auto-Submitted auto-replied header is silently dropped', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => 'auto-replied',
            'x_auto_response_suppress' => '',
            'precedence' => '',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with Auto-Submitted auto-generated header is silently dropped', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => 'auto-generated',
            'x_auto_response_suppress' => '',
            'precedence' => '',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with X-FusterAI-AutoReply header is silently dropped', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => '',
            'x_auto_response_suppress' => '',
            'precedence' => '',
            'x_fusterai_auto_reply' => '1',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with X-Auto-Response-Suppress header is silently dropped', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => '',
            'x_auto_response_suppress' => 'All',
            'precedence' => '',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with Precedence bulk header is silently dropped', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => '',
            'x_auto_response_suppress' => '',
            'precedence' => 'bulk',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with Precedence junk header is silently dropped', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => '',
            'x_auto_response_suppress' => '',
            'precedence' => 'junk',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with out-of-office subject is silently dropped', function () {
    $data = baseEmailData(['subject' => 'Out of Office: Re: Your ticket']);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with automatic reply subject is silently dropped', function () {
    $data = baseEmailData(['subject' => 'Automatic reply: We received your message']);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

test('email with Auto-Submitted no is treated as normal', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'headers' => [
            'auto_submitted' => 'no',
            'x_auto_response_suppress' => '',
            'precedence' => '',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
});

test('dropped auto-reply does not dispatch SendAutoReplyJob', function () {
    $data = baseEmailData([
        'headers' => [
            'auto_submitted' => 'auto-replied',
            'x_auto_response_suppress' => '',
            'precedence' => '',
            'x_fusterai_auto_reply' => '',
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    Queue::assertNotPushed(SendAutoReplyJob::class);
});

// ── CC storage ────────────────────────────────────────────────────────────────

test('CC recipients are stored in thread meta', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'cc' => [
            ['email' => 'cc1@example.com', 'name' => 'CC One'],
            ['email' => 'cc2@example.com', 'name' => 'CC Two'],
        ],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    $thread = Thread::whereHas('conversation', fn ($q) => $q->where('mailbox_id', $this->mailbox->id))
        ->latest()
        ->first();

    expect($thread->meta['cc'])->toHaveCount(2);
    expect($thread->meta['cc'][0]['email'])->toBe('cc1@example.com');
    expect($thread->meta['cc'][1]['email'])->toBe('cc2@example.com');
});

test('thread meta CC is empty array when no CC recipients', function () {
    $data = baseEmailData(['from_email' => $this->customer->email, 'cc' => []]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    $thread = Thread::whereHas('conversation', fn ($q) => $q->where('mailbox_id', $this->mailbox->id))
        ->latest()
        ->first();

    expect($thread->meta['cc'])->toBe([]);
});

// ── Subject normalization ─────────────────────────────────────────────────────

test('Fwd: prefix is stripped from subject when creating a new conversation', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'subject' => 'Fwd: Help with billing',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->value('subject'))->toBe('Help with billing');
});

test('Fw: prefix is stripped from subject', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'subject' => 'Fw: Invoice question',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->value('subject'))->toBe('Invoice question');
});

test('multiple forward prefixes are all stripped', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'subject' => 'Fwd: Fwd: Re: Help needed',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->value('subject'))->toBe('Help needed');
});

test('subject without prefix is kept as-is', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'subject' => 'My account is broken',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->value('subject'))->toBe('My account is broken');
});

// ── Thread matching ───────────────────────────────────────────────────────────

test('reply email is appended to existing conversation via In-Reply-To', function () {
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
        'customer_id' => $this->customer->id,
    ]);

    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'in_reply_to' => '<conversation-'.$conversation->id.'@fusterai>',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
    expect($conversation->fresh()->threads()->count())->toBe(1);
});

test('email with unknown In-Reply-To creates a new conversation', function () {
    $data = baseEmailData([
        'from_email' => $this->customer->email,
        'in_reply_to' => '<unknown-message-id@external.com>',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, $data))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
});

// Mail clients reply with In-Reply-To = the Message-ID of the email they reply to,
// and References = that email's References + its Message-ID (RFC 5322 §3.6.4).
// The IMAP library strips the angle brackets.

test('customer reply to an agent email joins the same conversation', function () {
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
        'customer_id' => $this->customer->id,
    ]);
    $agentThread = Thread::factory()->create(['conversation_id' => $conversation->id]);
    $agentMessageId = "thread-{$agentThread->id}-9b2f0c1e-1111-4a2b-8c3d-123456789abc@fusterai";

    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'from_email' => $this->customer->email,
        'in_reply_to' => $agentMessageId,
        'references' => "conversation-{$conversation->id}@fusterai {$agentMessageId}",
    ])))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
    expect($conversation->threads()->count())->toBe(2);
    Queue::assertNotPushed(SendAutoReplyJob::class);
});

test('customer follow-up replying to their own original email joins the same conversation', function () {
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
        'customer_id' => $this->customer->id,
        'channel_id' => 'original-123@mail.example.com',
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'from_email' => $this->customer->email,
        'in_reply_to' => 'original-123@mail.example.com',
        'references' => 'original-123@mail.example.com',
    ])))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
});

test('reply to a later customer message in the thread joins the same conversation', function () {
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
        'customer_id' => $this->customer->id,
    ]);
    Thread::factory()->create([
        'conversation_id' => $conversation->id,
        'meta' => ['message_id' => 'second-456@mail.example.com'],
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'from_email' => 'colleague@example.com',
        'in_reply_to' => 'second-456@mail.example.com',
    ])))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
});

test('a reference to a conversation in another mailbox does not join it', function () {
    $otherMailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $other = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $otherMailbox->id,
        'customer_id' => $this->customer->id,
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'from_email' => $this->customer->email,
        'in_reply_to' => "conversation-{$other->id}@fusterai",
    ])))->handle();

    expect($other->threads()->count())->toBe(0);
    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
});

// ── Quoted reply stripping ────────────────────────────────────────────────────

test('Gmail reply keeps the full customer message and drops the quote', function () {
    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'body_html' => '<div dir="ltr">I have a question about my invoice. The refund has not shown up on my statement.</div><br>'
            .'<div class="gmail_quote"><div dir="ltr" class="gmail_attr">On Tue, Nov 25, 2026 at 10:00 AM Acme Support &lt;<a href="mailto:help@acme.com">help@acme.com</a>&gt; wrote:<br></div>'
            .'<blockquote class="gmail_quote">Hi, we processed your refund.</blockquote></div>',
    ])))->handle();

    $body = strip_tags(Thread::first()->body);
    expect($body)->toContain('I have a question about my invoice. The refund has not shown up on my statement.')
        ->and($body)->not->toContain('we processed your refund')
        ->and($body)->not->toContain('wrote:');
});

test('plain-text reply keeps the full customer message and drops the quote', function () {
    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'body_html' => '',
        'body_text' => "Sorry, one more question on this.\n\nOn Tue, Nov 25, 2026 at 10:00 AM Acme Support <help@acme.com> wrote:\n> Hi, we processed your refund.",
    ])))->handle();

    $body = strip_tags(Thread::first()->body);
    expect($body)->toContain('Sorry, one more question on this.')
        ->and($body)->not->toContain('processed your refund');
});

test('customer text starting with "On" is not mistaken for a quote header', function () {
    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'body_html' => '<p>On Monday I ordered two items.</p><p>My colleague wrote: please check order 123.</p>',
    ])))->handle();

    expect(strip_tags(Thread::first()->body))
        ->toContain('On Monday I ordered two items.')
        ->toContain('please check order 123.');
});

test('Outlook reply drops the From/Sent/To/Subject quote block', function () {
    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'body_html' => '<div>I tried that and it did not work on my phone.</div><hr><div><b>From:</b> Acme Support<br><b>Sent:</b> Tuesday<br><b>To:</b> me<br><b>Subject:</b> Re: Help</div><div>Hi, we processed your refund.</div>',
    ])))->handle();

    $body = strip_tags(Thread::first()->body);
    expect($body)->toContain('I tried that and it did not work on my phone.')
        ->and($body)->not->toContain('processed your refund');
});

// ── Auto-reply detection ──────────────────────────────────────────────────────

test('a customer writing about auto-replies is not dropped', function () {
    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'subject' => 'My autoreply is not working',
    ])))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(1);
});

test('an "Automatic reply:" subject without headers is still dropped', function () {
    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'subject' => 'Automatic reply: Your ticket',
    ])))->handle();

    expect(Conversation::where('mailbox_id', $this->mailbox->id)->count())->toBe(0);
});

// ── Snooze ────────────────────────────────────────────────────────────────────

test('customer reply to a snoozed conversation brings it back to the inbox', function () {
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
        'customer_id' => $this->customer->id,
        'snoozed_until' => now()->addDays(3),
    ]);

    (new ProcessInboundEmailJob($this->mailbox->id, baseEmailData([
        'from_email' => $this->customer->email,
        'in_reply_to' => "conversation-{$conversation->id}@fusterai",
    ])))->handle();

    expect($conversation->fresh()->snoozed_until)->toBeNull();
});
