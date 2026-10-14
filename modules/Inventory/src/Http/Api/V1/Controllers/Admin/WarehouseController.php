<?php

declare(strict_types=1);

namespace Modules\Inventory\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Inventory\Application\Actions\DeleteWarehouse;
use Modules\Inventory\Application\Actions\SaveWarehouse;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Http\Api\V1\Resources\WarehouseResource;
use Modules\Inventory\Infrastructure\UniqueWarehouseCode;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Warehouse> */
final class WarehouseController extends CrudController
{
    protected string $model = Warehouse::class;

    protected string $resource = WarehouseResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('is_active'), AllowedFilter::exact('is_default'), AllowedFilter::partial('code')];
    }

    protected function sorts(): array
    {
        return ['code', 'priority', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'priority';
    }

    protected function includes(): array
    {
        return ['channelAssignments'];
    }

    protected function scope(Builder $query, Request $request): Builder
    {
        return $query;
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', new UniqueWarehouseCode($record instanceof Warehouse ? $record : null)],
            'name' => [$required, 'array', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                $texts = array_filter((array) $value, fn (mixed $text): bool => is_string($text) && trim($text) !== '');
                $keysValid = collect(array_keys((array) $value))->every(fn (mixed $key): bool => is_string($key) && preg_match('/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})?$/', $key) === 1);

                if ($texts === [] || ! $keysValid) {
                    $fail(__('validation.required', ['attribute' => $attribute]));
                }
            }],
            'name.*' => ['nullable', 'string', 'max:150'],
            'country_code' => [$required, 'string', 'size:2', Rule::exists('loc_countries', 'code')->where('is_active', true)],
            'address' => ['sometimes', 'array'],
            'address.region_code' => ['nullable', 'string', 'max:10'],
            'address.postcode' => ['nullable', 'string', 'max:16'],
            'address.city' => ['nullable', 'string', 'max:128'],
            'address.line1' => ['nullable', 'string', 'max:255'],
            'address.line2' => ['nullable', 'string', 'max:255'],
            'address.company' => ['nullable', 'string', 'max:255'],
            'address.phone' => ['nullable', 'string', 'max:32'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
            'priority' => ['sometimes', 'integer', 'between:0,32767'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'channels' => ['sometimes', 'array', 'max:100'],
            'channels.*.channel_id' => ['required', 'integer', 'min:1', 'distinct', Rule::exists('loc_channels', 'id')->whereNull('deleted_at')],
            'channels.*.priority' => ['sometimes', 'integer', 'between:0,32767'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        $channels = null;
        if (array_key_exists('channels', $data)) {
            $channels = [];
            foreach ((array) $data['channels'] as $assignment) {
                $channels[(int) $assignment['channel_id']] = (int) ($assignment['priority'] ?? 100);
            }
            unset($data['channels']);
        }

        if (isset($data['address'])) {
            $data['address'] = array_intersect_key((array) $data['address'], array_flip(['region_code', 'postcode', 'city', 'line1', 'line2', 'company', 'phone']));
        }

        /** @var Warehouse $record */
        return SaveWarehouse::make()->handle($record->exists ? $record : null, $data, $channels);
    }

    public function destroy(Request $request, string $id): Response
    {
        $warehouse = $this->find($id, $request);
        Gate::authorize('delete', $warehouse);

        DB::transaction(fn () => DeleteWarehouse::make()->handle($warehouse));

        return response()->noContent();
    }
}
