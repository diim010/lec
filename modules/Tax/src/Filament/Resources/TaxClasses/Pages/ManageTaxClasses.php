<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxClasses\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Tax\Filament\Resources\TaxClasses\TaxClassResource;

final class ManageTaxClasses extends ManageRecords
{
    protected static string $resource = TaxClassResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('3xl')];
    }
}
