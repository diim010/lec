<?php

declare(strict_types=1);

namespace Modules\Customer\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Domain\Concerns\HasPublicId;
use Modules\Core\Domain\Events\RecordsDomainEvents;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Customer\Database\Factories\CustomerFactory;
use Modules\Customer\Domain\Enums\CustomerStatus;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Events\CustomerAnonymized;
use Modules\Customer\Domain\Events\CustomerGroupChanged;
use Modules\Customer\Domain\Events\CustomerRegistered;
use Modules\Customer\Domain\Events\CustomerUpdated;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Customer aggregate root. `user_id` links to an Identity user by id only (NULL = guest / offline customer).
 * Anonymized customers keep their ids so orders and invoices stay intact, but hold no personal data.
 *
 * @property int $total Aggregate row count selected by the dashboard snapshot query.
 * @property int $persons Aggregate person count selected by the dashboard snapshot query.
 * @property int $businesses Aggregate business count selected by the dashboard snapshot query.
 * @property int $marketing Aggregate marketing-opt-in count selected by the dashboard snapshot query.
 * @property int $aggregate Aggregate count selected by the grouped dashboard query.
 */
#[Fillable(['user_id', 'group_id', 'type', 'email', 'first_name', 'last_name', 'phone', 'locale', 'currency', 'tax_id', 'birth_date', 'accepts_marketing', 'is_active', 'notes'])]
final class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasPublicId, LogsActivity, RecordsDomainEvents, SoftDeletes;

    protected $table = 'cust_customers';

    protected $attributes = ['type' => 'person', 'accepts_marketing' => false, 'is_active' => true];

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'birth_date' => 'date',
            'accepts_marketing' => 'boolean',
            'marketing_consent_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<CustomerGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id');
    }

    /**
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class, 'customer_id');
    }

    /**
     * @return HasOne<Address, $this>
     */
    public function defaultBillingAddress(): HasOne
    {
        return $this->hasOne(Address::class, 'customer_id')->where('is_default_billing', true);
    }

    /**
     * @return HasOne<Address, $this>
     */
    public function defaultShippingAddress(): HasOne
    {
        return $this->hasOne(Address::class, 'customer_id')->where('is_default_shipping', true);
    }

    /**
     * Emails are stored trimmed and lower-cased (unique index is on lower(email)).
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value): string => mb_strtolower(trim($value)));
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * @return Attribute<CustomerStatus, never>
     */
    protected function status(): Attribute
    {
        return Attribute::get(fn (): CustomerStatus => $this->resolveStatus());
    }

    private function resolveStatus(): CustomerStatus
    {
        if ($this->anonymized_at !== null) {
            return CustomerStatus::Anonymized;
        }

        return $this->is_active ? CustomerStatus::Active : CustomerStatus::Inactive;
    }

    /**
     * Case-insensitive match on email, phone and full name.
     *
     * @param  Builder<Customer>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';

        $query->where(fn (Builder $q) => $q
            ->where('email', 'ilike', $like)
            ->orWhere('phone', 'ilike', $like)
            ->orWhereRaw("(first_name || ' ' || last_name) ilike ?", [$like]));
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    /**
     * Takes a row lock on the customer and re-reads the anonymized state from the database, so a stale
     * in-memory instance can never write personal data after an erasure. Call inside a transaction.
     *
     * @throws DomainRuleViolation when the customer has been anonymized
     */
    public static function lockActive(int $id): void
    {
        $row = self::withTrashed()->whereKey($id)->lockForUpdate()->first(['id', 'anonymized_at']);

        if ($row === null || $row->anonymized_at !== null) {
            throw new DomainRuleViolation(__('customer::customers.errors.anonymized'), 'customer_anonymized', 409);
        }
    }

    /**
     * Keeps the consent timestamp (152-FZ / GDPR proof of consent) in line with the flag:
     * stamped when consent is given, cleared when it is withdrawn.
     */
    public function syncMarketingConsent(): void
    {
        if ($this->accepts_marketing && $this->marketing_consent_at === null) {
            $this->marketing_consent_at = now();
        } elseif (! $this->accepts_marketing && $this->marketing_consent_at !== null) {
            $this->marketing_consent_at = null;
        }
    }

    /**
     * Tax id is a business attribute; a person never keeps one.
     */
    public function normalizeForType(): void
    {
        if ($this->type === CustomerType::Person && $this->tax_id !== null) {
            $this->tax_id = null;
        }
    }

    public function recordRegistered(): void
    {
        $this->recordEvent(new CustomerRegistered(
            customerId: $this->id,
            customerUlid: (string) $this->public_id,
            userId: $this->user_id,
            groupId: $this->group_id,
            type: $this->type->value,
        ));
    }

    /**
     * @param  list<string>  $changed
     */
    public function recordUpdated(array $changed): void
    {
        $this->recordEvent(new CustomerUpdated($this->id, (string) $this->public_id, $changed));
    }

    public function recordGroupChanged(int $fromGroupId): void
    {
        $this->recordEvent(new CustomerGroupChanged($this->id, (string) $this->public_id, $fromGroupId, $this->group_id));
    }

    public function recordAnonymized(): void
    {
        $this->recordEvent(new CustomerAnonymized($this->id, (string) $this->public_id));
    }

    /**
     * Only non-personal attributes are audited; the activity log must never retain PII.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['group_id', 'type', 'is_active', 'accepts_marketing'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
