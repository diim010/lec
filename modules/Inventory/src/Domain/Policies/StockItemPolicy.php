<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;

/**
 * Stock items are a projection of the ledger: they are never created or deleted by hand. Quantities change
 * only through the ledger abilities (adjust, receive, transfer); `update` covers the policy settings.
 */
final class StockItemPolicy extends ResourcePolicy
{
    protected string $prefix = 'inventory.stock';

    public function create(Authenticatable $user): bool
    {
        return false;
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function adjust(Authenticatable $user, ?Model $record = null): bool
    {
        return $this->allows($user, 'adjust');
    }

    public function receive(Authenticatable $user, ?Model $record = null): bool
    {
        return $this->allows($user, 'receive');
    }

    public function transfer(Authenticatable $user, ?Model $record = null): bool
    {
        return $this->allows($user, 'transfer');
    }
}
