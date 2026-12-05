<?php

namespace App\Domains\Webhook\Jobs;

use App\Domains\Webhook\Models\WebhookDelivery;
use App\Support\SsrfGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sends one webhook delivery to its endpoint, signed with the webhook's secret.
 *
 * Receivers verify the request by computing
 * HMAC-SHA256(secret, "{X-FusterAI-Timestamp}.{raw body}") and comparing it with
 * the hex value in X-FusterAI-Signature (after the "sha256=" prefix).
 *
 * Queued only after the surrounding transaction commits, so a rolled-back change is never sent.
 */
class DeliverWebhookJob implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 30;

    /** Webhook (and so the delivery) was deleted before the job ran: nothing to send. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly WebhookDelivery $delivery)
    {
        $this->onQueue('webhooks');
    }

    /** Seconds to wait before each retry. */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(): void
    {
        $webhook = $this->delivery->webhook;

        // Test pings are allowed while disabled, so an endpoint can be checked before turning it on.
        if (! $webhook || (! $webhook->active && $this->delivery->event !== 'ping')) {
            $this->markFailed('Webhook is disabled.');

            return;
        }

        $this->delivery->increment('attempts');

        // Checked on every attempt: DNS for the host may have changed since the URL was saved.
        try {
            SsrfGuard::validate($webhook->url);
        } catch (\InvalidArgumentException $e) {
            $this->markFailed($e->getMessage());

            return;
        }

        $body = json_encode($this->delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = (string) time();

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'User-Agent' => 'FusterAI-Webhooks/1.0',
                    'X-FusterAI-Event' => $this->delivery->event,
                    'X-FusterAI-Delivery' => $this->delivery->id,
                    'X-FusterAI-Timestamp' => $timestamp,
                    'X-FusterAI-Signature' => 'sha256='.hash_hmac('sha256', "{$timestamp}.{$body}", $webhook->secret),
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);
        } catch (ConnectionException $e) {
            $this->delivery->update(['response_status' => null, 'error' => Str::limit($e->getMessage(), 490)]);

            throw $e;
        }

        // Only the status code is kept: storing response bodies would let a webhook URL
        // be used to read internal pages back through the delivery log.
        if ($response->successful()) {
            $this->delivery->update([
                'status' => 'success',
                'response_status' => $response->status(),
                'error' => null,
                'delivered_at' => now(),
            ]);

            return;
        }

        $this->delivery->update([
            'response_status' => $response->status(),
            'error' => "Endpoint responded with HTTP {$response->status()}.",
        ]);

        throw new \RuntimeException("Webhook endpoint responded with HTTP {$response->status()}.");
    }

    /** Called by the queue after the last attempt fails. */
    public function failed(?\Throwable $e): void
    {
        $this->delivery->update(['status' => 'failed']);
    }

    private function markFailed(string $error): void
    {
        $this->delivery->update(['status' => 'failed', 'error' => Str::limit($error, 490)]);
    }
}
