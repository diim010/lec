<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Webhooks;

use Illuminate\Support\Str;

/**
 * Sends a "webhook.ping" delivery to one endpoint to verify connectivity and signature handling.
 */
final class PingWebhook
{
    public function handle(WebhookEndpoint $endpoint): WebhookDelivery
    {
        $messageId = (string) Str::ulid();

        $delivery = $endpoint->deliveries()->create([
            'message_id' => $messageId,
            'event' => 'webhook.ping',
            'payload' => ['id' => $messageId, 'event' => 'webhook.ping', 'version' => 1, 'occurred_at' => now()->toAtomString(), 'data' => ['endpoint' => $endpoint->public_id]],
            'status' => 'pending',
            'next_attempt_at' => now(),
        ]);

        DeliverWebhook::dispatch($delivery->id);

        return $delivery;
    }
}
