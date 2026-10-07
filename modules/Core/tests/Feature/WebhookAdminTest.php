<?php

use Filament\Facades\Filament;
use Livewire\Livewire;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\CreateWebhookEndpoint;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\EditWebhookEndpoint;
use Modules\Core\Filament\Resources\WebhookEndpoints\Pages\ListWebhookEndpoints;
use Modules\Core\Infrastructure\Webhooks\WebhookEndpoint;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('creates a webhook endpoint with an encrypted secret', function () {
    $this->actingAs($this->superAdmin());

    Livewire::test(CreateWebhookEndpoint::class)
        ->fillForm(['name' => 'ERP', 'url' => 'https://93.184.216.34/hook', 'secret' => 'whsec_abc', 'events' => ['*'], 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $endpoint = WebhookEndpoint::query()->sole();
    expect($endpoint->secret)->toBe('whsec_abc')
        ->and(DB::table('core_webhook_endpoints')->value('secret'))->not->toBe('whsec_abc');

    Livewire::test(ListWebhookEndpoints::class)->assertCanSeeTableRecords([$endpoint]);
    Livewire::test(EditWebhookEndpoint::class, ['record' => $endpoint->public_id])->assertOk();
});

it('forbids webhook management without core.webhooks permissions', function () {
    $this->actingAs($this->userWithPermissions(['identity.users.view']))->get('/admin/webhook-endpoints')->assertForbidden();
});
