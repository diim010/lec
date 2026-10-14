<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Options\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Catalog\Filament\Resources\Options\OptionResource;
use Modules\Catalog\Filament\Resources\Options\Schemas\OptionForm;

final class CreateOption extends CreateRecord
{
    protected static string $resource = OptionResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return OptionForm::cleanData($data);
    }
}
