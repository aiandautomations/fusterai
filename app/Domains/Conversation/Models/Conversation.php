<?php

namespace App\Domains\Conversation\Models;

use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Enums\ChannelType;
use App\Enums\ConversationPriority;
use App\Enums\ConversationStatus;
use App\Models\ConversationRead;
use App\Models\User;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property bool $is_unread
 * @property-read Mailbox|null $mailbox
 * @property-read Customer|null $customer
 * @property-read User|null $assignedUser
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    use LogsActivity;
    use Searchable;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'priority', 'assigned_user_id', 'subject', 'snoozed_until'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('conversation');
    }

    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }

    protected $fillable = [
        'workspace_id',
        'mailbox_id',
        'customer_id',
        'assigned_user_id',
        'status',
        'priority',
        'subject',
        'channel_type',
        'channel_id',
        'ai_summary',
        'ai_tags',
        'last_reply_at',
        'snoozed_until',
        'starred',
    ];

    protected $casts = [
        'status' => ConversationStatus::class,
        'priority' => ConversationPriority::class,
        'channel_type' => ChannelType::class,
        'ai_tags' => 'array',
        'last_reply_at' => 'datetime',
        'snoozed_until' => 'datetime',
        'starred' => 'boolean',
    ];

    // ── Scout ────────────────────────────────────────────────────

    public function toSearchableArray(): array
    {
        // The database engine runs a LIKE on every key here, so it may only list real columns.
        if (config('scout.driver') === 'database') {
            return [
                'id' => $this->id,
                'subject' => $this->subject,
            ];
        }

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'mailbox_id' => $this->mailbox_id,
            'subject' => $this->subject,
            'status' => $this->status,
            'priority' => $this->priority,
            'customer' => $this->customer?->name,
            'customer_email' => $this->customer?->email,
            'last_reply_at' => $this->last_reply_at?->timestamp,
        ];
    }

    public function searchableAs(): string
    {
        return 'conversations';
    }

    // ── Relations ────────────────────────────────────────────────

    /** @return BelongsTo<Mailbox, $this> */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** @return HasMany<Thread, $this> */
    public function threads(): HasMany
    {
        return $this->hasMany(Thread::class)->orderBy('created_at');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'conversation_tag');
    }

    public function folders(): BelongsToMany
    {
        return $this->belongsToMany(Folder::class, 'conversation_folder');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'followers');
    }

    public function aiSuggestions(): HasMany
    {
        return $this->hasMany(AiSuggestion::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(ConversationRead::class);
    }

    // ── Scopes ───────────────────────────────────────────────────

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('status', 'closed');
    }

    public function scopeAssignedTo(Builder $query, int $userId): Builder
    {
        return $query->where('assigned_user_id', $userId);
    }

    public function scopeUnassigned(Builder $query): Builder
    {
        return $query->whereNull('assigned_user_id');
    }

    public function scopeForMailbox(Builder $query, int $mailboxId): Builder
    {
        return $query->where('mailbox_id', $mailboxId);
    }

    /**
     * Conversations the user may see: same workspace, and for non-admins with
     * mailbox assignments, only those mailboxes (mirrors ConversationPolicy::view).
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        $query->where('workspace_id', $user->workspace_id);

        $mailboxIds = $user->restrictedMailboxIds();

        return $mailboxIds === null ? $query : $query->whereIn('mailbox_id', $mailboxIds);
    }

    public function scopeSnoozed(Builder $query): Builder
    {
        return $query->whereNotNull('snoozed_until')->where('snoozed_until', '>', now());
    }

    // ── Helpers ──────────────────────────────────────────────────

    public function isOpen(): bool
    {
        return $this->status === ConversationStatus::Open;
    }

    public function isClosed(): bool
    {
        return $this->status === ConversationStatus::Closed;
    }

    public function isSnoozed(): bool
    {
        return $this->snoozed_until && $this->snoozed_until->isFuture();
    }

    /** Public broadcast channel for a live chat visitor, keyed by their random visitor ID. */
    public function visitorChannel(): string
    {
        return "livechat.{$this->channel_id}";
    }
}
