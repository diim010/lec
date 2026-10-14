<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceLists\Pages;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Pricing\Application\Actions\SavePriceList;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Filament\Resources\PriceLists\PriceListResource;
use Modules\Pricing\Filament\Support\HaltsOnRuleViolation;

final class EditPriceList extends EditRecord
{
    use HaltsOnRuleViolation;

    protected static string $resource = PriceListResource::class;

    protected function getHeaderActions(): array
    {
        return [PriceListResource::deleteAction()];
    }

    public function getSubheading(): ?string
    {
        /** @var PriceList $list */
        $list = $this->getRecord();

        return $list->currency.' · '.$list->type->getLabel();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var PriceList $record */
        return $this->guardRules(fn (): Model => SavePriceList::make()->handle($record, $data));
    }
}
