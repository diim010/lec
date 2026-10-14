<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxZones\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Tax\Filament\Resources\TaxZones\TaxZoneResource;

final class CreateTaxZone extends CreateRecord
{
    protected static string $resource = TaxZoneResource::class;
}
