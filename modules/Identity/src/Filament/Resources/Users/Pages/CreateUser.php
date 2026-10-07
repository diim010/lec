<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Users\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Identity\Filament\Resources\Users\UserResource;

final class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}
