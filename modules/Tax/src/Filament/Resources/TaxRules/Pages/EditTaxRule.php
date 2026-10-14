<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxRules\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Tax\Filament\Resources\TaxRules\TaxRuleResource;

final class EditTaxRule extends EditRecord
{
    protected static string $resource = TaxRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return TaxRuleResource::normalise($data);
    }
}
