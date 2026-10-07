<?php

declare(strict_types=1);

namespace Modules\Identity\Filament\Resources\Roles\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Identity\Filament\Resources\Roles\RoleResource;

final class CreateRole extends CreateRecord
{
    use SyncsPermissionMatrix;

    protected static string $resource = RoleResource::class;
}
