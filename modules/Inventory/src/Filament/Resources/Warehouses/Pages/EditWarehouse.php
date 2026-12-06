<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\Warehouses\Pages;

use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Filament\Resources\Warehouses\WarehouseResource;
use Modules\Inventory\Filament\Support\SavesWarehouse;

final class EditWarehouse extends EditRecord
{
    protected static string $resource = WarehouseResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Warehouse $warehouse */
        $warehouse = $this->getRecord();

        $data['channels'] = $warehouse->channelAssignments()->orderBy('priority')->get()
            ->map(fn ($assignment): array => ['channel_id' => $assignment->channel_id, 'priority' => $assignment->priority])->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            /** @var Warehouse $record */
            return SavesWarehouse::persist($record, $data);
        } catch (DomainRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            $this->halt();

            throw $e;
        }
    }
}
