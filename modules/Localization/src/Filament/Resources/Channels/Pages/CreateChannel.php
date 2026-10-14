<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Channels\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Localization\Filament\Resources\Channels\ChannelResource;

final class CreateChannel extends CreateRecord
{
    protected static string $resource = ChannelResource::class;
}
