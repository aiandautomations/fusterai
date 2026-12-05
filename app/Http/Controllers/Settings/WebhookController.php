<?php

namespace App\Http\Controllers\Settings;

use App\Domains\Webhook\Models\Webhook;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreWebhookRequest;
use App\Http\Requests\Settings\UpdateWebhookRequest;
use App\Services\WebhookService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WebhookController extends Controller
{
    public function __construct(private WebhookService $service) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Webhook::class);

        return Inertia::render('Settings/Webhooks', [
            'webhooks' => $this->service->list($request->user()->workspace_id),
            'events' => Webhook::EVENTS,
        ]);
    }

    public function store(StoreWebhookRequest $request): RedirectResponse
    {
        $this->service->create($request->validated(), $request->user()->workspace_id);

        return back()->with('success', 'Webhook created.');
    }

    public function update(UpdateWebhookRequest $request, Webhook $webhook): RedirectResponse
    {
        $this->service->update($webhook, $request->validated());

        return back()->with('success', 'Webhook updated.');
    }

    public function destroy(Webhook $webhook): RedirectResponse
    {
        $this->authorize('delete', $webhook);
        $this->service->delete($webhook);

        return back()->with('success', 'Webhook deleted.');
    }

    public function test(Webhook $webhook): RedirectResponse
    {
        $this->authorize('update', $webhook);
        $this->service->sendTest($webhook);

        return back()->with('success', 'Test event queued. Refresh in a moment to see the result.');
    }
}
