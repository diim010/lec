<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceRules\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Pricing\Application\Actions\SavePriceRule;
use Modules\Pricing\Domain\Models\PriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\PriceRuleResource;
use Modules\Pricing\Filament\Support\HaltsOnRuleViolation;
use Modules\Pricing\Filament\Support\PriceRuleFormState;

final class EditPriceRule extends EditRecord
{
    use HaltsOnRuleViolation;

    protected static string $resource = PriceRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PriceRule $rule */
        $rule = $this->getRecord();

        return PriceRuleFormState::fill($rule);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var PriceRule $record */
        return $this->guardRules(fn (): Model => SavePriceRule::make()->handle($record, PriceRuleFormState::toAttributes($data)));
    }
}
