<?php

namespace Database\Factories;

use App\Domains\Webhook\Models\Webhook;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Webhook>
 */
class WebhookFactory extends Factory
{
    protected $model = Webhook::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            // A public IP literal so SsrfGuard passes without a DNS lookup in tests.
            'url' => 'https://93.184.216.34/hooks/fusterai',
            'secret' => 'whsec_'.bin2hex(random_bytes(32)),
            'events' => array_keys(Webhook::EVENTS),
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
