<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Action;
use Modules\Customer\Domain\Enums\AddressType;
use Modules\Customer\Domain\Models\Address;

/**
 * Soft-deletes an address; when it was a default, the oldest remaining address takes over.
 */
final class DeleteAddress extends Action
{
    public function handle(Address $address): void
    {
        DB::transaction(function () use ($address): void {
            $address->delete();

            foreach (AddressType::cases() as $type) {
                if (! $address->isDefaultFor($type)) {
                    continue;
                }

                $successor = Address::query()->where('customer_id', $address->customer_id)->orderBy('id')->first();
                $successor?->forceFill([$type->column() => true])->save();
            }
        });
    }
}
