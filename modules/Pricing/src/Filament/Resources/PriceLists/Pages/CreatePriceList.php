<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceLists\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Pricing\Application\Actions\SavePriceList;
use Modules\Pricing\Filament\Resources\PriceLists\PriceListResource;
use Modules\Pricing\Filament\Support\HaltsOnRuleViolation;

final class CreatePriceList extends CreateRecord
{
    use HaltsOnRuleViolation;

    protected static string $resource = PriceListResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->guardRules(fn (): Model => SavePriceList::make()->handle(null, $data));
    }
}
