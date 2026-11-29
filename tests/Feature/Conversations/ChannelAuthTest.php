<?php

use App\Domains\Conversation\Models\Conversation;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Models\Workspace;
use Illuminate\Support\Facades\Broadcast;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->agent = agentUser($this->workspace);
    $this->support = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $sales = Mailbox::factory()->create(['workspace_id' => $this->workspace->id]);
    $customer = Customer::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->agent->mailboxes()->attach($this->support->id);

    $attributes = ['workspace_id' => $this->workspace->id, 'customer_id' => $customer->id];
    $this->allowed = Conversation::factory()->create([...$attributes, 'mailbox_id' => $this->support->id]);
    $this->restricted = Conversation::factory()->create([...$attributes, 'mailbox_id' => $sales->id]);
});

// The test broadcaster is "null" and skips auth, so the registered callbacks are called directly.
function channelCallback(string $name): Closure
{
    return Broadcast::getChannels()[$name];
}

test('conversation channel follows the agent\'s mailbox access', function () {
    $auth = channelCallback('conversation.{conversationId}');

    expect($auth($this->agent, $this->allowed->id))->toBeTrue();
    expect($auth($this->agent, $this->restricted->id))->toBeFalse();
});

test('presence channel follows the agent\'s mailbox access', function () {
    $auth = channelCallback('conversation.{conversationId}.presence');

    expect($auth($this->agent, $this->allowed->id))->toMatchArray(['id' => $this->agent->id]);
    expect($auth($this->agent, $this->restricted->id))->toBeFalse();
});

test('conversation channel rejects users from another workspace', function () {
    $outsider = agentUser();

    expect(channelCallback('conversation.{conversationId}')($outsider, $this->allowed->id))->toBeFalse();
});
