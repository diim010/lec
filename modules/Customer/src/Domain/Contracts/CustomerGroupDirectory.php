<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Contracts;

use Modules\Customer\Application\Data\CustomerGroupData;

interface CustomerGroupDirectory
{
    public function find(int $groupId): ?CustomerGroupData;

    public function default(): CustomerGroupData;
}
