<?php

declare(strict_types=1);

namespace Modules\Tenancy\Filament\Resources\Distributors\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Tenancy\Filament\Resources\Distributors\DistributorResource;

final class ManageDistributors extends ManageRecords
{
    protected static string $resource = DistributorResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('2xl')];
    }
}
