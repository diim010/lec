<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

use Modules\Inventory\Application\Actions\SaveWarehouse;
use Modules\Inventory\Domain\Models\Warehouse;

/**
 * Bridges the form state (channels repeater) to the SaveWarehouse action shared with the API.
 */
final class SavesWarehouse
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function persist(?Warehouse $warehouse, array $data): Warehouse
    {
        $channels = [];
        foreach ((array) ($data['channels'] ?? []) as $assignment) {
            if (isset($assignment['channel_id'])) {
                $channels[(int) $assignment['channel_id']] = (int) ($assignment['priority'] ?? 100);
            }
        }
        unset($data['channels']);

        return SaveWarehouse::make()->handle($warehouse, $data, $channels);
    }
}
