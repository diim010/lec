<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Infrastructure\Outbox\EventCatalog;
use Modules\Core\Infrastructure\Outbox\Outbox;
use Modules\Core\Infrastructure\Outbox\RelayOutbox;
use Modules\Core\Infrastructure\Webhooks\DeliverWebhook;
use Modules\Core\Infrastructure\Webhooks\WebhookDelivery;
use Modules\Core\Infrastructure\Webhooks\WebhookEndpoint;
use Modules\Core\Infrastructure\Webhooks\WebhookSignature;
use Modules\Core\Tests\Fixtures\ThingHappened;

beforeEach(function () {
    app(EventCatalog::class)->register(ThingHappened::class);
    config(['webhooks.allowed_hosts' => ['hooks.example.test', 'down.example.test']]);
});

it('writes events to the outbox atomically with the business transaction', function () {
    try {
        DB::transaction(function () {
            app(Outbox::class)->record(new ThingHappened(1));
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('core_outbox_messages')->count())->toBe(0);

    Event::fake([ThingHappened::class]);
    DB::transaction(fn () => app(Outbox::class)->record(new ThingHappened(2)));

    expect(DB::table('core_outbox_messages')->where('name', 'test.thing.happened')->count())->toBe(1);
    Event::assertDispatched(ThingHappened::class, fn (ThingHappened $e) => $e->thingId === 2);
});

it('relays outbox messages to subscribed endpoints with a verifiable signature', function () {
    Http::fake(['hooks.example.test/*' => Http::response('ok', 200)]);

    $subscribed = WebhookEndpoint::create(['name' => 'ERP', 'url' => 'https://hooks.example.test/erp', 'secret' => 'whsec_test', 'events' => ['thing.happened']]);
    WebhookEndpoint::create(['name' => 'Other', 'url' => 'https://hooks.example.test/other', 'secret' => 's', 'events' => ['order.placed']]);

    DB::table('core_outbox_messages')->delete();
    DB::transaction(fn () => app(Outbox::class)->record(new ThingHappened(42)));
    (new RelayOutbox)->handle();

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->endpoint_id)->toBe($subscribed->id)
        ->and($delivery->status)->toBe('succeeded')
        ->and($delivery->payload['event'])->toBe('thing.happened')
        ->and($delivery->payload['data'])->toBe(['thing_id' => 42]);

    Http::assertSent(function (Request $request) {
        return $request->url() === 'https://hooks.example.test/erp'
            && WebhookSignature::verify('whsec_test', $request->body(), $request->header('Webhook-Signature')[0]);
    });

    expect(DB::table('core_outbox_messages')->whereNull('published_at')->count())->toBe(0);
});

it('backs off on failure, marks dead after max attempts and disables flapping endpoints', function () {
    Http::fake(['*' => Http::response('boom', 500)]);
    Queue::fake(); // retries are re-queued with a delay, not executed inline
    $endpoint = WebhookEndpoint::create(['name' => 'Down', 'url' => 'https://down.example.test', 'secret' => 's', 'events' => ['*']]);
    $delivery = $endpoint->deliveries()->create(['message_id' => str()->ulid(), 'event' => 'x', 'payload' => [], 'status' => 'pending']);

    (new DeliverWebhook($delivery->id))->handle();
    expect($delivery->fresh()->status)->toBe('failed')
        ->and($delivery->fresh()->next_attempt_at)->not->toBeNull();
    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job) => $job->deliveryId === $delivery->id);

    $delivery->forceFill(['attempts' => DeliverWebhook::MAX_ATTEMPTS - 1, 'next_attempt_at' => now()])->save();
    $endpoint->forceFill(['consecutive_failures' => WebhookEndpoint::DISABLE_AFTER_FAILURES - 1])->save();
    (new DeliverWebhook($delivery->id))->handle();

    expect($delivery->fresh()->status)->toBe('dead')
        ->and($endpoint->fresh()->is_active)->toBeFalse();
});

it('rejects stale or tampered signatures', function () {
    $header = WebhookSignature::sign('k', '{"a":1}', time() - 3600);

    expect(WebhookSignature::verify('k', '{"a":1}', $header))->toBeFalse()
        ->and(WebhookSignature::verify('k', '{"a":2}', WebhookSignature::sign('k', '{"a":1}', time())))->toBeFalse()
        ->and(WebhookSignature::verify('k', '{"a":1}', WebhookSignature::sign('k', '{"a":1}', time())))->toBeTrue();
});

it('never sends the same delivery twice when jobs race', function () {
    Http::fake(['*' => Http::response('ok', 200)]);
    $endpoint = WebhookEndpoint::create(['name' => 'E', 'url' => 'https://hooks.example.test/e', 'secret' => 's', 'events' => ['*']]);
    $delivery = $endpoint->deliveries()->create(['message_id' => str()->ulid(), 'event' => 'x', 'payload' => [], 'status' => 'pending']);

    (new DeliverWebhook($delivery->id))->handle();
    (new DeliverWebhook($delivery->id))->handle();

    Http::assertSentCount(1);
});
