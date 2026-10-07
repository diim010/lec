<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Delivers one webhook with exponential back-off. After MAX_ATTEMPTS the delivery is
 * marked "dead"; an endpoint failing DISABLE_AFTER_FAILURES times in a row is disabled.
 */
final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, Queueable;

    public const MAX_ATTEMPTS = 6;

    /** Seconds before attempt n+1. */
    public const BACKOFF = [60, 300, 1800, 7200, 43200];

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(): void
    {
        // Claim the delivery atomically: concurrent jobs (retry + sweeper) cannot both send it.
        $claimed = WebhookDelivery::query()
            ->whereKey($this->deliveryId)
            ->whereIn('status', ['pending', 'failed'])
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update(['status' => 'sending', 'updated_at' => now()]);

        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);

        if ($claimed === 0 || $delivery === null || ! $delivery->endpoint?->is_active) {
            if ($claimed === 1 && $delivery !== null) {
                $delivery->forceFill(['status' => 'failed', 'next_attempt_at' => now()->addHour()])->save();
            }

            return;
        }

        $endpoint = $delivery->endpoint;
        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $started = hrtime(true);
        $status = null;
        $responseBody = null;

        try {
            $vetted = OutboundUrlGuard::vet($endpoint->url);
            if ($vetted['error'] !== null) {
                throw new \RuntimeException($vetted['error']);
            }

            // Pin the connection to the vetted address (no DNS rebinding between check and request).
            $curl = $vetted['ips'] === [] ? [] : ['curl' => [CURLOPT_RESOLVE => [
                $vetted['host'].':'.$vetted['port'].':'.implode(',', array_map(fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip, $vetted['ips'])),
            ]]];

            $response = Http::timeout(10)
                ->withOptions($curl)
                ->withoutRedirecting()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'User-Agent' => config('app.name').' Webhooks',
                    'Webhook-Id' => $delivery->message_id,
                    'Webhook-Event' => $delivery->event,
                    'Webhook-Signature' => WebhookSignature::sign($endpoint->secret, $body, time()),
                ])
                ->withBody($body)
                ->post($endpoint->url);

            $status = $response->status();
            $responseBody = mb_substr($response->body(), 0, 2048);
            $ok = $response->successful();
        } catch (Throwable $e) {
            $responseBody = mb_substr($e->getMessage(), 0, 2048);
            $ok = false;
        }

        $attempts = $delivery->attempts + 1;
        $delivery->forceFill([
            'attempts' => $attempts,
            'response_status' => $status,
            'response_body' => $responseBody,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);

        if ($ok) {
            $delivery->forceFill(['status' => 'succeeded', 'next_attempt_at' => null])->save();
            $endpoint->forceFill(['consecutive_failures' => 0, 'last_success_at' => now()])->save();

            return;
        }

        $dead = $attempts >= self::MAX_ATTEMPTS;
        $nextAttemptAt = $dead ? null : now()->addSeconds(self::BACKOFF[$attempts - 1] ?? 43200);
        $delivery->forceFill([
            'status' => $dead ? 'dead' : 'failed',
            'next_attempt_at' => $nextAttemptAt,
        ])->save();

        $endpoint->increment('consecutive_failures');
        if ($endpoint->consecutive_failures >= WebhookEndpoint::DISABLE_AFTER_FAILURES) {
            $endpoint->forceFill(['is_active' => false, 'disabled_reason' => 'Too many consecutive failures'])->save();
        }

        if (! $dead) {
            self::dispatch($delivery->id)->delay($nextAttemptAt);
        }
    }
}
