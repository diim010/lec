<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\Warehouses\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Filament\Resources\Warehouses\WarehouseResource;
use Modules\Inventory\Filament\Support\SavesWarehouse;

final class CreateWarehouse extends CreateRecord
{
    protected static string $resource = WarehouseResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return SavesWarehouse::persist(null, $data);
        } catch (DomainRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            $this->halt();

            throw $e;
        }
    }
}
