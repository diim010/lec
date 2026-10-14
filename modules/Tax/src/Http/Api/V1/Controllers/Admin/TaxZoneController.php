<?php

declare(strict_types=1);

namespace Modules\Tax\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Tax\Domain\Models\TaxZone;
use Modules\Tax\Http\Api\V1\Resources\TaxZoneResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<TaxZone> */
final class TaxZoneController extends CrudController
{
    protected string $model = TaxZone::class;

    protected string $resource = TaxZoneResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('is_active')];
    }

    protected function sorts(): array
    {
        return ['code', 'priority', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function includes(): array
    {
        return ['members'];
    }

    protected function rules(?Model $record): array
    {
        $required = $record ? 'sometimes' : 'required';

        return [
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('tax_zones', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'priority' => ['sometimes', 'integer', 'between:-32768,32767'],
            'is_active' => ['sometimes', 'boolean'],
            'members' => ['sometimes', 'array'],
            'members.*.country_code' => ['required', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'members.*.region_code' => ['nullable', 'string', 'max:10'],
            'members.*.postcode_pattern' => ['nullable', 'string', 'max:64'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        $members = $data['members'] ?? null;
        unset($data['members']);

        $record->fill($data)->save();

        if (is_array($members)) {
            $record->members()->delete();
            $record->members()->createMany(array_map(fn (array $m): array => [
                'country_code' => $m['country_code'],
                'region_code' => $m['region_code'] ?? null,
                'postcode_pattern' => $m['postcode_pattern'] ?? null,
            ], $members));
        }

        return $record->load('members');
    }
}
