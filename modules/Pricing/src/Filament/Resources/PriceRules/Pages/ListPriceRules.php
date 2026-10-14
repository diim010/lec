<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceRules\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Pricing\Filament\Resources\PriceRules\PriceRuleResource;

final class ListPriceRules extends ListRecords
{
    protected static string $resource = PriceRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
