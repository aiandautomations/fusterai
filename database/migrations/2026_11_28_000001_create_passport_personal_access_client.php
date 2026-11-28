<?php

use Illuminate\Database\Migrations\Migration;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/**
 * API keys (Settings → API Keys) and MCP token auth need a Passport personal access client.
 * Creating it here covers fresh installs and existing installs that upgrade.
 */
return new class extends Migration
{
    private const CLIENT_NAME = 'FusterAI Personal Access Client';

    public function up(): void
    {
        $exists = Client::query()
            ->where('revoked', false)
            ->get()
            ->contains(fn (Client $client) => $client->hasGrantType('personal_access'));

        if (! $exists) {
            app(ClientRepository::class)->createPersonalAccessGrantClient(
                self::CLIENT_NAME,
                config('auth.guards.api.provider'),
            );
        }
    }

    public function down(): void
    {
        Client::query()->where('name', self::CLIENT_NAME)->delete();
    }
};
