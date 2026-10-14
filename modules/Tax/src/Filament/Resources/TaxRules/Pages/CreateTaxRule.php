<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxRules\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Tax\Filament\Resources\TaxRules\TaxRuleResource;

final class CreateTaxRule extends CreateRecord
{
    protected static string $resource = TaxRuleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return TaxRuleResource::normalise($data);
    }
}
