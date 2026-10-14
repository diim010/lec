<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Locales\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Localization\Filament\Resources\Locales\LocaleResource;

final class ManageLocales extends ManageRecords
{
    protected static string $resource = LocaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->modalWidth('2xl'),
        ];
    }
}
