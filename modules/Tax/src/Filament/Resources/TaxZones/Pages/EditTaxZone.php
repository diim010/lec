<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxZones\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Filament\Resources\TaxZones\TaxZoneResource;

final class EditTaxZone extends EditRecord
{
    protected static string $resource = TaxZoneResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->hidden(fn (TaxZone $record): bool => $record->rates()->exists())];
    }
}
