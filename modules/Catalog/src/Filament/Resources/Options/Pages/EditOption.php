<?php

declare(strict_types=1);

namespace Modules\Catalog\Filament\Resources\Options\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Catalog\Domain\Models\Option;
use Modules\Catalog\Filament\Resources\Options\OptionResource;
use Modules\Catalog\Filament\Resources\Options\Schemas\OptionForm;
use Modules\Catalog\Filament\Resources\Options\Tables\OptionsTable;

final class EditOption extends EditRecord
{
    protected static string $resource = OptionResource::class;

    protected function getHeaderActions(): array
    {
        return [OptionsTable::deleteAction(DeleteAction::make())];
    }

    public function getSubheading(): ?string
    {
        $option = $this->getRecord();

        return $option instanceof Option ? $option->code.' · '.$option->type->getLabel() : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return OptionForm::cleanData($data);
    }
}
