<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Authorization\ResourcePolicy;

final class ProductPolicy extends ResourcePolicy
{
    protected string $prefix = 'catalog.products';

    public function publish(Authenticatable $user, Model $record): bool
    {
        return $this->allows($user, 'publish');
    }
}
