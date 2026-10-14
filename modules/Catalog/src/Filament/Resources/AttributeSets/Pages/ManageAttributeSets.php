<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\AttributeSets\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Modules\Catalog\Filament\Resources\AttributeSets\AttributeSetResource;

final class ManageAttributeSets extends ManageRecords
{
    protected static string $resource = AttributeSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth('4xl')
                ->using(fn (array $data): Model => AttributeSetResource::persist(null, $data)),
        ];
    }
}
