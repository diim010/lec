<?php

declare(strict_types=1);

namespace Modules\Marketing\Filament\Resources\Campaigns\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Marketing\Filament\Resources\Campaigns\CampaignResource;

final class ManageCampaigns extends ManageRecords
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('2xl')];
    }
}
