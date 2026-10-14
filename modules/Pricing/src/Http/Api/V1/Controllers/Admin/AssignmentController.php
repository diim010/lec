<?php

declare(strict_types=1);

namespace Modules\Pricing\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Pricing\Application\Actions\AssignPriceList;
use Modules\Pricing\Application\Data\AssignmentScope;
use Modules\Pricing\Domain\Models\PriceList;
use Modules\Pricing\Domain\Models\PriceListAssignment;
use Modules\Pricing\Http\Api\V1\Resources\AssignmentResource;

/**
 * Assignments of ONE list: /price-lists/{list}/assignments (permissions pricing.price_lists.*).
 *
 * @extends CrudController<PriceListAssignment>
 */
final class AssignmentController extends CrudController
{
    protected string $model = PriceListAssignment::class;

    protected string $resource = AssignmentResource::class;

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query->where('price_list_id', $this->list($request)->id);
    }

    protected function sorts(): array
    {
        return ['priority', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return '-priority';
    }

    protected function rules(?Model $record): array
    {
        if ($record) {
            return ['priority' => ['required', 'integer', 'between:-32768,32767']];
        }

        $scope = ['channel_id', 'customer_group_id', 'customer_id', 'company_id'];
        $others = fn (string $field): array => array_values(array_diff($scope, [$field]));

        return [
            'channel_id' => ['nullable', 'integer', 'min:1', Rule::exists('loc_channels', 'id'), 'required_without_all:'.implode(',', $others('channel_id'))],
            'customer_group_id' => ['nullable', 'integer', 'min:1', Rule::exists('cust_customer_groups', 'id'), 'required_without_all:'.implode(',', $others('customer_group_id'))],
            'customer_id' => ['nullable', 'integer', 'min:1', Rule::exists('cust_customers', 'id'), 'required_without_all:'.implode(',', $others('customer_id'))],
            'company_id' => ['nullable', 'integer', 'min:1', 'required_without_all:'.implode(',', $others('company_id'))],
            'priority' => ['sometimes', 'integer', 'between:-32768,32767'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        if ($record->exists) {
            $record->fill(['priority' => $data['priority']])->save();

            return $record;
        }

        return AssignPriceList::make()->handle(
            $this->list($request),
            new AssignmentScope($data['channel_id'] ?? null, $data['customer_group_id'] ?? null, $data['customer_id'] ?? null, $data['company_id'] ?? null),
            (int) ($data['priority'] ?? 0),
        );
    }


    /**
     * Nested routes carry the list before the record id and Laravel passes route parameters
     * positionally, so the record actions take both and delegate to the CRUD base.
     */
    public function showRecord(Request $request, string $list, string $id): JsonResource|JsonResponse
    {
        return $this->show($request, $id);
    }

    public function updateRecord(Request $request, string $list, string $id): JsonResource|JsonResponse
    {
        return $this->update($request, $id);
    }

    public function destroyRecord(Request $request, string $list, string $id): Response
    {
        return $this->destroy($request, $id);
    }

    private function list(Request $request): PriceList
    {
        return PriceList::query()->where('public_id', (string) $request->route('list'))->firstOrFail();
    }
}
