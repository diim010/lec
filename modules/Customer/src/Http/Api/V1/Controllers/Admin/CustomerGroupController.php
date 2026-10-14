<?php

declare(strict_types=1);

namespace Modules\Customer\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Domain\Exceptions\DomainRuleViolation;
use Modules\Core\Http\Api\CrudController;
use Modules\Customer\Domain\Models\CustomerGroup;
use Modules\Customer\Http\Api\V1\Resources\CustomerGroupResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<CustomerGroup> */
final class CustomerGroupController extends CrudController
{
    protected string $model = CustomerGroup::class;

    protected string $resource = CustomerGroupResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('is_b2b')];
    }

    protected function sorts(): array
    {
        return ['code', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('cust_customer_groups', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'is_b2b' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function destroy(Request $request, string $id): Response
    {
        $group = $this->find($id, $request);
        Gate::authorize('delete', $group);

        if ($group->customers()->withTrashed()->exists()) {
            throw new DomainRuleViolation(__('customer::groups.errors.has_customers'), 'group_in_use', 409);
        }

        DB::transaction(fn () => $group->delete());

        return response()->noContent();
    }
}
