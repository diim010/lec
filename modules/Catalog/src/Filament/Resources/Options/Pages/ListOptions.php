<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Options\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Catalog\Filament\Resources\Options\OptionResource;

final class ListOptions extends ListRecords
{
    protected static string $resource = OptionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
