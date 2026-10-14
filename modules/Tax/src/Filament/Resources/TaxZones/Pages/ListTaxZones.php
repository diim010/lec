<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxZones\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Tax\Filament\Resources\TaxZones\TaxZoneResource;

final class ListTaxZones extends ListRecords
{
    protected static string $resource = TaxZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
