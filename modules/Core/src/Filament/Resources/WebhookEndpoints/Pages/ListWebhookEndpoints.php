<?php

declare(strict_types=1);

namespace Modules\Core\Filament\Resources\WebhookEndpoints\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Core\Filament\Resources\WebhookEndpoints\WebhookEndpointResource;

final class ListWebhookEndpoints extends ListRecords
{
    protected static string $resource = WebhookEndpointResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
