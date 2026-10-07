<?php

declare(strict_types=1);

namespace Modules\Core\Infrastructure\Outbox;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Infrastructure\Webhooks\DeliverWebhook;
use Modules\Core\Infrastructure\Webhooks\WebhookEndpoint;

/**
 * Publishes unpublished outbox messages: fans each one out into webhook deliveries
 * for subscribed endpoints. Safe to run concurrently (SKIP LOCKED) and repeatedly.
 */
final class RelayOutbox implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 30;

    public function handle(): int
    {
        $published = 0;

        do {
            $batch = DB::transaction(function (): int {
                $messages = DB::table('core_outbox_messages')
                    ->whereNull('published_at')
                    ->where('available_at', '<=', now())
                    ->orderBy('id')
                    ->limit(100)
                    ->lock('FOR UPDATE SKIP LOCKED')
                    ->get();

                $published = [];
                foreach ($messages as $message) {
                    try {
                        DB::transaction(fn () => $this->fanOut($message)); // savepoint per message
                        $published[] = $message->id;
                    } catch (\Throwable $e) {
                        // A poison message must not block the relay: back off and record the error.
                        $attempts = (int) $message->attempts + 1;
                        DB::table('core_outbox_messages')->where('id', $message->id)->update([
                            'attempts' => $attempts,
                            'last_error' => mb_substr($e->getMessage(), 0, 2000),
                            // after 10 attempts the message parks (≈ dead letter) until an operator resets available_at
                            'available_at' => $attempts >= 10 ? now()->addYears(100) : now()->addSeconds(min(3600, 30 * 2 ** $attempts)),
                        ]);
                        report($e);
                    }
                }

                DB::table('core_outbox_messages')->whereIn('id', $published)->update(['published_at' => now()]);

                return $messages->count();
            });

            $published += $batch;
        } while ($batch === 100);

        return $published;
    }

    /**
     * Re-queues webhook deliveries whose delayed retry job was lost (worker restart, flushed queue).
     */
    public static function sweepDueDeliveries(): int
    {
        $due = DB::table('core_webhook_deliveries')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereIn('status', ['failed', 'pending'])->where('next_attempt_at', '<=', now()->subMinutes(5)))
                // a worker died mid-send
                ->orWhere(fn ($q) => $q->where('status', 'sending')->where('updated_at', '<=', now()->subMinutes(15))))
            ->limit(500)
            ->pluck('id');

        DB::table('core_webhook_deliveries')->whereIn('id', $due)->where('status', 'sending')
            ->update(['status' => 'failed', 'next_attempt_at' => now()]);

        foreach ($due as $id) {
            DeliverWebhook::dispatch((int) $id);
        }

        return $due->count();
    }

    private function fanOut(object $message): void
    {
        $eventClass = app(EventCatalog::class)->classFor((string) $message->name);
        $alias = $eventClass ? $eventClass::webhookAlias() : null;

        if ($alias === null) {
            return;
        }

        $envelope = json_decode((string) $message->payload, true, flags: JSON_THROW_ON_ERROR);
        $envelope['event'] = $alias;

        foreach (WebhookEndpoint::query()->subscribedTo($alias)->get() as $endpoint) {
            $deliveryId = DB::table('core_webhook_deliveries')->insertGetId([
                'public_id' => (string) str()->ulid(),
                'endpoint_id' => $endpoint->getKey(),
                'message_id' => $message->message_id,
                'event' => $alias,
                'payload' => json_encode($envelope, JSON_THROW_ON_ERROR),
                'status' => 'pending',
                'next_attempt_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DeliverWebhook::dispatch($deliveryId)->afterCommit();
        }
    }
}
