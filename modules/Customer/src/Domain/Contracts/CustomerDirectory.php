<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Contracts;

use Modules\Core\Domain\Address\Address;
use Modules\Customer\Application\Data\AddressData;
use Modules\Customer\Application\Data\CustomerData;
use Modules\Customer\Domain\Enums\AddressType;

/**
 * Read access to customers for other modules. Soft-deleted customers are not found.
 */
interface CustomerDirectory
{
    public function find(int $customerId): ?CustomerData;

    public function findByPublicId(string $publicId): ?CustomerData;

    public function findByUserId(int $userId): ?CustomerData;

    public function findByEmail(string $email): ?CustomerData;

    /**
     * @return list<AddressData>
     */
    public function addresses(int $customerId): array;

    public function defaultAddress(int $customerId, AddressType $type): ?Address;
}
