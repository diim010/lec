<?php

declare(strict_types=1);

namespace Modules\SocialPromotion\Filament\Resources\ReachSnapshots\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Modules\SocialPromotion\Filament\Resources\ReachSnapshots\ReachSnapshotResource;

final class ManageReachSnapshots extends ManageRecords
{
    protected static string $resource = ReachSnapshotResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ReachSnapshotResource::importAction(),
        ];
    }
}
