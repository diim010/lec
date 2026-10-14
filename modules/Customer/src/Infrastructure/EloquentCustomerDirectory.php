<?php

declare(strict_types=1);

namespace Modules\Customer\Infrastructure;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Domain\Address\Address as AddressSnapshot;
use Modules\Customer\Application\Data\AddressData;
use Modules\Customer\Application\Data\CustomerData;
use Modules\Customer\Domain\Contracts\CustomerDirectory;
use Modules\Customer\Domain\Enums\AddressType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;

final class EloquentCustomerDirectory implements CustomerDirectory
{
    public function find(int $customerId): ?CustomerData
    {
        return $this->map($this->query()->find($customerId));
    }

    public function findByPublicId(string $publicId): ?CustomerData
    {
        return $this->map($this->query()->where('public_id', $publicId)->first());
    }

    public function findByUserId(int $userId): ?CustomerData
    {
        return $this->map($this->query()->where('user_id', $userId)->first());
    }

    public function findByEmail(string $email): ?CustomerData
    {
        return $this->map($this->query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first());
    }

    public function addresses(int $customerId): array
    {
        return Address::query()
            ->where('customer_id', $customerId)
            ->orderBy('id')
            ->get()
            ->map(fn (Address $address): AddressData => self::addressToData($address))
            ->all();
    }

    public function defaultAddress(int $customerId, AddressType $type): ?AddressSnapshot
    {
        return Address::query()
            ->where('customer_id', $customerId)
            ->where($type->column(), true)
            ->first()
            ?->toSnapshot();
    }

    /**
     * @return Builder<Customer>
     */
    private function query(): Builder
    {
        return Customer::query()->with(['defaultBillingAddress', 'defaultShippingAddress']);
    }

    private function map(?Customer $customer): ?CustomerData
    {
        return $customer === null ? null : self::toData($customer);
    }

    public static function toData(Customer $customer): CustomerData
    {
        return new CustomerData(
            id: $customer->id,
            publicId: (string) $customer->public_id,
            userId: $customer->user_id,
            groupId: $customer->group_id,
            type: $customer->type,
            email: $customer->email,
            firstName: $customer->first_name,
            lastName: $customer->last_name,
            phone: $customer->phone,
            locale: $customer->locale,
            currency: $customer->currency,
            taxId: $customer->tax_id,
            acceptsMarketing: $customer->accepts_marketing,
            isActive: $customer->is_active,
            isAnonymized: $customer->isAnonymized(),
            defaultBillingAddress: $customer->defaultBillingAddress?->toSnapshot(),
            defaultShippingAddress: $customer->defaultShippingAddress?->toSnapshot(),
        );
    }

    public static function addressToData(Address $address): AddressData
    {
        return new AddressData(
            id: $address->id,
            publicId: (string) $address->public_id,
            label: $address->label,
            address: $address->toSnapshot(),
            taxId: $address->tax_id,
            isDefaultBilling: $address->is_default_billing,
            isDefaultShipping: $address->is_default_shipping,
        );
    }
}
