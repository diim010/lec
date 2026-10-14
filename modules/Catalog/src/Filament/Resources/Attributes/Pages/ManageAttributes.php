<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Attributes\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Catalog\Filament\Resources\Attributes\AttributeResource;

final class ManageAttributes extends ManageRecords
{
    protected static string $resource = AttributeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('4xl')->mutateDataUsing(fn (array $data): array => AttributeResource::cleanData($data))];
    }
}
