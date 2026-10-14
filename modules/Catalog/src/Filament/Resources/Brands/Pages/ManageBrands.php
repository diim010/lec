<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Brands\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Catalog\Filament\Resources\Brands\BrandResource;

final class ManageBrands extends ManageRecords
{
    protected static string $resource = BrandResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('2xl')->mutateDataUsing(fn (array $data): array => BrandResource::cleanData($data))];
    }
}
