<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Actions;

use Modules\Core\Application\Action;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;

/**
 * Subject-access export (GDPR art. 15 / 152-FZ): every personal datum the module holds about a customer.
 */
final class ExportCustomerData extends Action
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Customer $customer): array
    {
        activity('customer')
            ->performedOn($customer)
            ->causedBy(request()->user() ?? auth()->user())
            ->event('exported')
            ->log('Customer data exported');

        return [
            'id' => $customer->public_id,
            'type' => $customer->type->value,
            'email' => $customer->email,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'phone' => $customer->phone,
            'locale' => $customer->locale,
            'currency' => $customer->currency,
            'tax_id' => $customer->tax_id,
            'notes' => $customer->notes,
            'birth_date' => $customer->birth_date?->toDateString(),
            'accepts_marketing' => $customer->accepts_marketing,
            'marketing_consent_at' => $customer->marketing_consent_at?->toIso8601String(),
            'created_at' => $customer->created_at?->toIso8601String(),
            'addresses' => $customer->addresses()->withTrashed()->orderBy('id')->get()->map(fn (Address $address): array => [
                'id' => $address->public_id,
                'label' => $address->label,
                ...$address->toSnapshot()->toArray(),
                'tax_id' => $address->tax_id,
            ])->all(),
        ];
    }
}
