<?php

namespace App\Domains\Webhook\Models;

use App\Models\Workspace;
use Database\Factories\WebhookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Webhook extends Model
{
    /** @use HasFactory<WebhookFactory> */
    use HasFactory;

    /** Events a webhook can subscribe to, with labels for the settings UI. */
    public const EVENTS = [
        'conversation.created' => 'Conversation created',
        'conversation.status_changed' => 'Conversation status changed',
        'conversation.assigned' => 'Conversation assigned or unassigned',
        'message.received' => 'Customer message received',
        'reply.created' => 'Agent reply created',
    ];

    /** Maximum webhooks per workspace. */
    public const MAX_PER_WORKSPACE = 20;

    protected static function newFactory(): WebhookFactory
    {
        return WebhookFactory::new();
    }

    protected $fillable = ['workspace_id', 'url', 'secret', 'events', 'active'];

    protected $hidden = ['secret'];

    protected $casts = [
        'secret' => 'encrypted',
        'events' => 'array',
        'active' => 'boolean',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
