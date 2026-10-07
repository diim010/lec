<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Activities\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\Identity\Filament\Resources\Activities\ActivityResource;

final class ListActivities extends ListRecords
{
    protected static string $resource = ActivityResource::class;
}
