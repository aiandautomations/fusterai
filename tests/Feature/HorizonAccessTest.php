<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('only super admins can view horizon', function () {
    $workspace = workspace();
    $superAdmin = User::factory()->create(['workspace_id' => $workspace->id, 'role' => 'super_admin']);

    expect(Gate::forUser($superAdmin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser(adminUser($workspace))->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(agentUser($workspace))->allows('viewHorizon'))->toBeFalse();
});

test('horizon pages allow the eval and font sources its dashboard needs', function () {
    $superAdmin = User::factory()->create(['workspace_id' => workspace()->id, 'role' => 'super_admin']);

    $csp = $this->actingAs($superAdmin)->get('/horizon/dashboard')
        ->assertOk()
        ->headers->get('Content-Security-Policy');

    expect($csp)->toContain("'unsafe-eval'")->toContain('https://fonts.bunny.net');
});

test('app pages keep a CSP without unsafe-eval', function () {
    $csp = $this->actingAs(adminUser())->get('/dashboard')->headers->get('Content-Security-Policy');

    expect($csp)->not->toContain("'unsafe-eval'")->not->toContain('fonts.bunny.net');
});
