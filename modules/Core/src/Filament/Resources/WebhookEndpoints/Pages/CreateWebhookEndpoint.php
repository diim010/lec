<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\WebhookEndpoints\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Core\Filament\Resources\WebhookEndpoints\WebhookEndpointResource;

final class CreateWebhookEndpoint extends CreateRecord
{
    protected static string $resource = WebhookEndpointResource::class;
}
