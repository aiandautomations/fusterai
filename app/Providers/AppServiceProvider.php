<?php

namespace App\Providers;

use App\Domains\AI\Models\KnowledgeBase;
use App\Domains\AI\Models\Module;
use App\Domains\Automation\Models\AutomationRule;
use App\Domains\Conversation\Models\Conversation;
use App\Domains\Conversation\Models\Folder;
use App\Domains\Conversation\Models\Tag;
use App\Domains\Conversation\Models\Thread;
use App\Domains\Customer\Models\Customer;
use App\Domains\Mailbox\Models\Mailbox;
use App\Domains\Webhook\Models\Webhook;
use App\Models\CannedResponse;
use App\Models\User;
use App\Policies\AutomationRulePolicy;
use App\Policies\CannedResponsePolicy;
use App\Policies\ConversationPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\FolderPolicy;
use App\Policies\KnowledgeBasePolicy;
use App\Policies\MailboxPolicy;
use App\Policies\TagPolicy;
use App\Policies\UserPolicy;
use App\Policies\WebhookPolicy;
use App\Services\WebhookService;
use App\Support\Hooks;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // ── Force HTTPS in production ────────────────────────────────────────────
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        // ── Policies ─────────────────────────────────────────────────────────────
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Folder::class, FolderPolicy::class);
        Gate::policy(Mailbox::class, MailboxPolicy::class);
        Gate::policy(KnowledgeBase::class, KnowledgeBasePolicy::class);
        Gate::policy(AutomationRule::class, AutomationRulePolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(CannedResponse::class, CannedResponsePolicy::class);
        Gate::policy(Webhook::class, WebhookPolicy::class);

        // ── Gates for non-model authorization ────────────────────────────────────
        // Reports has no model — gate is the right tool here
        Gate::define('access-reports', fn (User $u) => $u->isManager());
        // admin+ can change workspace settings
        Gate::define('manage-settings', fn (User $u) => $u->isAdmin());

        // ── Outgoing webhooks ────────────────────────────────────────────────────
        // Model events (not hooks) so every code path is covered: UI, API, MCP,
        // inbound channels, modules and scheduled jobs.
        Conversation::created(fn (Conversation $c) => app(WebhookService::class)->conversationCreated($c));
        Conversation::updated(fn (Conversation $c) => app(WebhookService::class)->conversationUpdated($c));
        Thread::created(fn (Thread $t) => app(WebhookService::class)->threadCreated($t));
        Thread::updated(fn (Thread $t) => app(WebhookService::class)->threadUpdated($t));

        // ── Use MCP's Passport authorization view for the OAuth consent screen ───
        Passport::authorizationView(function (array $parameters): Response {
            return response()->view('mcp.authorize', $parameters);
        });

        // Scramble: document bearer token auth on all API endpoints
        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure(SecurityScheme::http('bearer'));
            });

        // Mark hooks as booted — any hook registered after this point is post-boot
        // and will log a warning (unsafe in Octane workers where process persists across requests).
        $this->app->booted(fn () => Hooks::markBooted());

        // Share data with all Inertia pages
        // Note: auth, flash, mailboxes, tags, branding, appearance are shared via HandleInertiaRequests
        // flash is NOT shared here — it is owned by HandleInertiaRequests (which also shares token)
        Inertia::share([
            'folders' => fn () => request()->user()
                ? Folder::where('workspace_id', request()->user()->workspace_id)
                    ->withCount(['conversations as open_count' => fn ($q) => $q->where('status', 'open')])
                    ->orderBy('order')
                    ->get(['id', 'name', 'color', 'icon', 'order'])
                : [],
            // Cached for 5 min; flushed immediately when a module is toggled.
            'activeModules' => fn () => Cache::remember(
                'active_modules',
                now()->addMinutes(5),
                fn () => Module::where('active', true)->pluck('alias')->values()
            ),
        ]);
    }
}
