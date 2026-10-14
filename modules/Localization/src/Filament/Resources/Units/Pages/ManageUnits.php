<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Units\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Localization\Filament\Resources\Units\UnitOfMeasureResource;

final class ManageUnits extends ManageRecords
{
    protected static string $resource = UnitOfMeasureResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('2xl')];
    }
}
