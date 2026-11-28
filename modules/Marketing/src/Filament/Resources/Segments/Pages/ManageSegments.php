<?php

declare(strict_types=1);

namespace Modules\Marketing\Filament\Resources\Segments\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Marketing\Filament\Resources\Segments\SegmentResource;

final class ManageSegments extends ManageRecords
{
    protected static string $resource = SegmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('2xl')];
    }
}
