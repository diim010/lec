<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Channels\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Localization\Filament\Resources\Channels\ChannelResource;

final class EditChannel extends EditRecord
{
    protected static string $resource = ChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
