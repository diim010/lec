<?php

declare(strict_types=1);

namespace Modules\Localization\Filament\Resources\Countries\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\Localization\Filament\Resources\Countries\CountryResource;

final class EditCountry extends EditRecord
{
    protected static string $resource = CountryResource::class;
}
