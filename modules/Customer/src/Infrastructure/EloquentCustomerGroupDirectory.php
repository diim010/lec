<?php

declare(strict_types=1);

namespace Modules\Customer\Infrastructure;

use LogicException;
use Modules\Customer\Application\Data\CustomerGroupData;
use Modules\Customer\Domain\Contracts\CustomerGroupDirectory;
use Modules\Customer\Domain\Models\CustomerGroup;

final class EloquentCustomerGroupDirectory implements CustomerGroupDirectory
{
    public function find(int $groupId): ?CustomerGroupData
    {
        $group = CustomerGroup::query()->find($groupId);

        return $group === null ? null : self::toData($group);
    }

    public function default(): CustomerGroupData
    {
        $group = CustomerGroup::query()->orderByDesc('is_default')->orderBy('id')->first()
            ?? throw new LogicException('No customer group configured. Run the Customer seeder or create a group.');

        return self::toData($group);
    }

    public static function toData(CustomerGroup $group): CustomerGroupData
    {
        return new CustomerGroupData(
            id: $group->id,
            publicId: (string) $group->public_id,
            code: $group->code,
            name: (string) $group->getTranslation('name', app()->getLocale()),
            isB2b: $group->is_b2b,
            isDefault: $group->is_default,
        );
    }
}
