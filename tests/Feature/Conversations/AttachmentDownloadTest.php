<?php

use App\Domains\Conversation\Models\Attachment;
use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Thread;
use App\Domains\Mailbox\Models\Mailbox;
use App\Models\Workspace;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('filesystems.default'));

    $this->workspace = Workspace::factory()->create();
    $this->mailbox = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $conversation = Conversation::factory()->create([
        'workspace_id' => $this->workspace->id,
        'mailbox_id' => $this->mailbox->id,
    ]);
    $this->thread = Thread::factory()->create(['conversation_id' => $conversation->id]);
});

function storedAttachment(Thread $thread, string $filename, string $mime): Attachment
{
    $path = "attachments/{$thread->conversation_id}/{$filename}";
    Storage::put($path, 'file-contents');

    return $thread->attachments()->create([
        'filename' => $filename,
        'path' => $path,
        'mime_type' => $mime,
        'size' => 13,
    ]);
}

test('agent can open an attachment on a conversation in their workspace', function () {
    $attachment = storedAttachment($this->thread, 'invoice.pdf', 'application/pdf');

    $response = $this->actingAs(agentUser($this->workspace))->get($attachment->url);

    $response->assertOk();
    expect($response->streamedContent())->toBe('file-contents');
});

test('attachment url points to the authorized route', function () {
    $attachment = storedAttachment($this->thread, 'invoice.pdf', 'application/pdf');

    expect($attachment->url)->toBe("/attachments/{$attachment->id}");
});

test('images are shown inline, other files are downloaded', function () {
    $agent = agentUser($this->workspace);
    $image = storedAttachment($this->thread, 'photo.png', 'image/png');
    $html = storedAttachment($this->thread, 'page.html', 'text/html');
    $svg = storedAttachment($this->thread, 'logo.svg', 'image/svg+xml');

    expect($this->actingAs($agent)->get($image->url)->headers->get('Content-Disposition'))->toStartWith('inline');
    expect($this->actingAs($agent)->get($html->url)->headers->get('Content-Disposition'))->toStartWith('attachment');
    expect($this->actingAs($agent)->get($svg->url)->headers->get('Content-Disposition'))->toStartWith('attachment');
});

test('agent from another workspace cannot open the attachment', function () {
    $attachment = storedAttachment($this->thread, 'invoice.pdf', 'application/pdf');

    $this->actingAs(agentUser(Workspace::factory()->create()))
        ->get($attachment->url)
        ->assertForbidden();
});

test('agent restricted to another mailbox cannot open the attachment', function () {
    $attachment = storedAttachment($this->thread, 'invoice.pdf', 'application/pdf');
    $agent = agentUser($this->workspace);
    $agent->mailboxes()->attach(Mailbox::factory()->create(['workspace_id' => $this->workspace->id]));

    $this->actingAs($agent)->get($attachment->url)->assertForbidden();
});

test('guests are redirected to login', function () {
    $attachment = storedAttachment($this->thread, 'invoice.pdf', 'application/pdf');

    $this->get($attachment->url)->assertRedirect('/login');
});

test('missing file returns 404', function () {
    $attachment = $this->thread->attachments()->create([
        'filename' => 'gone.pdf',
        'path' => 'attachments/missing/gone.pdf',
        'mime_type' => 'application/pdf',
        'size' => 1,
    ]);

    $this->actingAs(agentUser($this->workspace))->get($attachment->url)->assertNotFound();
});
