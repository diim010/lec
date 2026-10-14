<?php

declare(strict_types=1);

namespace Modules\Pricing\Filament\Resources\PriceRules\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Pricing\Application\Actions\SavePriceRule;
use Modules\Pricing\Filament\Resources\PriceRules\PriceRuleResource;
use Modules\Pricing\Filament\Support\HaltsOnRuleViolation;
use Modules\Pricing\Filament\Support\PriceRuleFormState;

final class CreatePriceRule extends CreateRecord
{
    use HaltsOnRuleViolation;

    protected static string $resource = PriceRuleResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->guardRules(fn (): Model => SavePriceRule::make()->handle(null, PriceRuleFormState::toAttributes($data)));
    }
}
