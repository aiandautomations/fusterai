<?php

namespace App\Policies;

use App\Domains\Webhook\Models\Webhook;
use App\Models\User;

/**
 * Webhooks send workspace data to outside URLs, so only admins manage them.
 * There is deliberately no super-admin bypass: the workspace check applies to everyone.
 */
class WebhookPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Webhook $webhook): bool
    {
        return $user->isAdmin() && $user->workspace_id === $webhook->workspace_id;
    }

    public function delete(User $user, Webhook $webhook): bool
    {
        return $user->isAdmin() && $user->workspace_id === $webhook->workspace_id;
    }
}
