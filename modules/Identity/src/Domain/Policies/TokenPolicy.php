<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Policies;

use Modules\Core\Authorization\ResourcePolicy;

final class TokenPolicy extends ResourcePolicy
{
    protected string $prefix = 'identity.tokens';
}
