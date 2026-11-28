<?php

use App\Models\Workspace;
use Laravel\Passport\Client;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->admin = adminUser($this->workspace);
});

test('migrations create a personal access client exactly once', function () {
    $migration = require database_path('migrations/2026_11_28_000001_create_passport_personal_access_client.php');
    $personalClients = fn () => Client::all()->filter(fn (Client $c) => $c->hasGrantType('personal_access'))->count();

    // Created by the migration during test setup
    expect($personalClients())->toBe(1);

    // Re-running is a no-op
    $migration->up();
    expect($personalClients())->toBe(1);

    // Recreated when missing (e.g. an install from before this fix that ran `migrate` again)
    Client::query()->delete();
    $migration->up();
    expect($personalClients())->toBe(1);
});

test('api keys page is accessible to admin', function () {
    $this->actingAs($this->admin)
        ->get('/settings/api-keys')
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('Settings/ApiKeys')->has('tokens'));
});

test('admin can create an api key', function () {
    $this->actingAs($this->admin)
        ->post('/settings/api-keys', ['name' => 'My Integration'])
        ->assertRedirect('/settings/api-keys')
        ->assertSessionHas('token')
        ->assertSessionHas('success');

    expect($this->admin->tokens()->where('name', 'My Integration')->exists())->toBeTrue();
});

test('api key name is required', function () {
    $this->actingAs($this->admin)
        ->post('/settings/api-keys', ['name' => ''])
        ->assertSessionHasErrors('name');
});

test('admin can revoke an api key', function () {
    $token = $this->admin->createToken('Test Token');
    $id = $token->token->id;

    $this->actingAs($this->admin)
        ->delete("/settings/api-keys/{$id}")
        ->assertRedirect('/settings/api-keys');

    expect($this->admin->tokens()->findOrFail($id)->revoked)->toBeTrue();
});

test('admin cannot revoke a token belonging to another user', function () {
    $other = adminUser($this->workspace);
    $otherToken = $other->createToken('Other Token');
    $id = $otherToken->token->id;

    $this->actingAs($this->admin)
        ->delete("/settings/api-keys/{$id}")
        ->assertNotFound();
});

test('api keys page lists only non-revoked tokens', function () {
    $this->admin->createToken('Active Token');
    $revokedToken = $this->admin->createToken('Revoked Token');
    $revokedToken->token->update(['revoked' => true]);

    $this->actingAs($this->admin)
        ->get('/settings/api-keys')
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('tokens.0.name', 'Active Token')->count('tokens', 1));
});
