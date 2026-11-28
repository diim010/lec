<?php

declare(strict_types=1);

namespace Modules\Marketing\Filament\Resources\Promotions\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Marketing\Filament\Resources\Promotions\PromotionResource;

final class ManagePromotions extends ManageRecords
{
    protected static string $resource = PromotionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('3xl')];
    }
}
