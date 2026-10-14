<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;
use Modules\Inventory\Domain\Models\Warehouse;

final class WarehousePolicy extends ResourcePolicy
{
    protected string $prefix = 'inventory.warehouses';

    /**
     * The default warehouse is the fallback for receipts and cannot be removed; move the flag first.
     */
    public function delete(Authenticatable $user, Model $record): bool
    {
        return ! ($record instanceof Warehouse && $record->is_default) && parent::delete($user, $record);
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return false;
    }
}
