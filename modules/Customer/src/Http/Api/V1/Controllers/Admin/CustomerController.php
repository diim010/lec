<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Customer\Application\Actions\AnonymizeCustomer;
use Modules\Customer\Application\Actions\ExportCustomerData;
use Modules\Customer\Application\Actions\RegisterCustomer;
use Modules\Customer\Application\Actions\RestoreCustomer;
use Modules\Customer\Application\Actions\UpdateCustomer;
use Modules\Customer\Domain\Enums\CustomerStatus;
use Modules\Customer\Domain\Enums\CustomerType;
use Modules\Customer\Domain\Models\Address;
use Modules\Customer\Domain\Models\Customer;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Http\Api\V1\AddressRules;
use Modules\Customer\Http\Api\V1\Resources\CustomerResource;
use Modules\Customer\Infrastructure\UniqueCustomerEmail;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Customer> */
final class CustomerController extends CrudController
{
    protected string $model = Customer::class;

    protected string $resource = CustomerResource::class;

    protected function filters(): array
    {
        return [
            AllowedFilter::callback('email', fn (Builder $query, mixed $value) => $query->whereRaw('lower(email) = ?', [mb_strtolower(trim((string) $value))])),
            AllowedFilter::exact('type'),
            AllowedFilter::callback('group', fn (Builder $query, mixed $value) => $query->whereHas(
                'group',
                fn (Builder $group) => $group->where('public_id', (string) $value)->orWhere('code', (string) $value),
            )),
            AllowedFilter::callback('status', fn (Builder $query, mixed $value) => match (CustomerStatus::tryFrom((string) $value)) {
                CustomerStatus::Active => $query->whereNull('anonymized_at')->where('is_active', true),
                CustomerStatus::Inactive => $query->whereNull('anonymized_at')->where('is_active', false),
                CustomerStatus::Anonymized => $query->whereNotNull('anonymized_at'),
                null => $query->whereRaw('false'),
            }),
            AllowedFilter::callback('accepts_marketing', fn (Builder $query, mixed $value) => $query->where('accepts_marketing', filter_var($value, FILTER_VALIDATE_BOOLEAN))),
            AllowedFilter::callback('search', fn (Builder $query, mixed $value) => $query->scopes(['search' => (string) $value])),
        ];
    }

    protected function sorts(): array
    {
        return ['created_at', 'email', 'last_name'];
    }

    protected function includes(): array
    {
        return ['addresses', 'group'];
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        $rules = [
            'group' => ['sometimes', 'string', Rule::exists('cust_customer_groups', 'public_id')],
            'type' => [$required, Rule::enum(CustomerType::class)],
            'email' => [$required, 'email:rfc', 'max:255', new UniqueCustomerEmail($record?->getKey())],
            'first_name' => [$required, 'string', 'max:100'],
            'last_name' => [$required, 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'locale' => ['nullable', 'string', 'max:10', 'exists:loc_locales,code'],
            'currency' => ['nullable', 'string', 'size:3', 'exists:loc_currencies,code'],
            'tax_id' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'accepts_marketing' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];

        if ($record === null) {
            $rules['addresses'] = ['sometimes', 'array', 'max:20'];
            $rules += AddressRules::for('addresses.*.');
        }

        return $rules;
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        /** @var Customer $record */
        $addresses = $data['addresses'] ?? [];
        unset($data['addresses']);

        if (isset($data['group'])) {
            $data['group_id'] = CustomerGroup::query()->where('public_id', $data['group'])->value('id');
        }
        unset($data['group']);

        return $record->exists
            ? UpdateCustomer::make()->handle($record, $data)
            : RegisterCustomer::make()->handle($data, $addresses);
    }

    /**
     * `?include=addresses` exposes street, phone and tax id, so it needs `customer.addresses.view` as well:
     * without it the request is rejected with 403 (index and show alike).
     */
    protected function scope(Builder $query, Request $request): Builder
    {
        $includes = array_map('trim', explode(',', implode(',', Arr::flatten((array) $request->query('include', [])))));

        if (collect($includes)->contains(fn (string $include): bool => $include === 'addresses' || str_starts_with($include, 'addresses.'))) {
            Gate::authorize('viewAny', Address::class);
        }

        return $query;
    }

    public function restore(Request $request, string $id): JsonResource
    {
        $customer = $this->findWithTrashed($id);
        Gate::authorize('restore', $customer);

        return new CustomerResource(RestoreCustomer::make()->handle($customer)->refresh());
    }

    /**
     * Erasure and subject access must also reach soft-deleted customers.
     */
    private function findWithTrashed(string $id): Customer
    {
        return Customer::withTrashed()->where('public_id', $id)->firstOrFail();
    }

    public function anonymize(Request $request, string $id): JsonResource
    {
        $customer = $this->findWithTrashed($id);
        Gate::authorize('anonymize', $customer);

        $request->validate(['confirm' => ['required', 'accepted']]);

        return new CustomerResource(AnonymizeCustomer::make()->handle($customer)->refresh());
    }

    public function export(Request $request, string $id): JsonResponse
    {
        $customer = $this->findWithTrashed($id);
        Gate::authorize('export', $customer);

        return response()->json(['data' => ExportCustomerData::make()->handle($customer)]);
    }
}
