<?php

declare(strict_types=1);

namespace Modules\Customer\Infrastructure;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Customer\Domain\Models\Customer;

/**
 * Case-insensitive email uniqueness among non-deleted customers (mirrors the partial unique index).
 */
final readonly class UniqueCustomerEmail implements ValidationRule
{
    public function __construct(private ?int $ignoreCustomerId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = Customer::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower(trim((string) $value))])
            ->when($this->ignoreCustomerId !== null, fn ($query) => $query->whereKeyNot($this->ignoreCustomerId))
            ->exists();

        if ($taken) {
            $fail(__('customer::customers.errors.email_taken'));
        }
    }
}
