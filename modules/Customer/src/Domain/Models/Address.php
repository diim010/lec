<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Address\Address as AddressSnapshot;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Customer\Database\Factories\AddressFactory;
use Modules\Customer\Domain\Enums\AddressType;

/**
 * A customer's saved address. Contains personal data, so it is deliberately not audited.
 */
#[Fillable(['label', 'first_name', 'last_name', 'company', 'line1', 'line2', 'city', 'region_code', 'postcode', 'country_code', 'phone', 'tax_id', 'is_default_billing', 'is_default_shipping'])]
final class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $table = 'cust_addresses';

    protected $attributes = ['is_default_billing' => false, 'is_default_shipping' => false];

    protected static function newFactory(): AddressFactory
    {
        return AddressFactory::new();
    }

    protected static function booted(): void
    {
        // At most one default address of each type per customer (partial unique index backs this up).
        self::saving(function (self $address): void {
            foreach (AddressType::cases() as $type) {
                $column = $type->column();

                if ($address->getAttribute($column) && $address->isDirty($column)) {
                    $address->newQueryWithoutScopes()
                        ->where('customer_id', $address->customer_id)
                        ->when($address->exists, fn ($query) => $query->whereKeyNot($address->getKey()))
                        ->where($column, true)
                        ->update([$column => false]);
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default_billing' => 'boolean', 'is_default_shipping' => 'boolean'];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function isDefaultFor(AddressType $type): bool
    {
        return (bool) $this->getAttribute($type->column());
    }

    public function toSnapshot(): AddressSnapshot
    {
        return AddressSnapshot::fromArray($this->only([
            'country_code', 'region_code', 'postcode', 'city', 'line1', 'line2', 'company', 'first_name', 'last_name', 'phone',
        ]));
    }
}
