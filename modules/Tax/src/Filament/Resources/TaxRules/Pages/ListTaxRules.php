<?php

declare(strict_types=1);

namespace Modules\Tax\Filament\Resources\TaxRules\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Tax\Filament\Resources\TaxRules\TaxRuleResource;

final class ListTaxRules extends ListRecords
{
    protected static string $resource = TaxRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
