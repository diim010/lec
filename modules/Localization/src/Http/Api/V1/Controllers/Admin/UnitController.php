<?php

declare(strict_types=1);

namespace Modules\Localization\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Core\Http\Api\CrudController;
use Modules\Localization\Domain\Enums\UnitDimension;
use Modules\Localization\Domain\Models\UnitOfMeasure;
use Modules\Localization\Http\Api\V1\Resources\UnitResource;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<UnitOfMeasure> */
final class UnitController extends CrudController
{
    protected string $model = UnitOfMeasure::class;

    protected string $resource = UnitResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('dimension'), AllowedFilter::exact('code')];
    }

    protected function sorts(): array
    {
        return ['code'];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function includes(): array
    {
        return ['baseUnit'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => [$record ? 'sometimes' : 'required', 'string', 'max:16', 'alpha_dash', Rule::unique('loc_units_of_measure', 'code')->ignore($record)],
            'name' => [$record ? 'sometimes' : 'required', 'array'],
            'symbol' => [$record ? 'sometimes' : 'required', 'array'],
            'dimension' => [$record ? 'sometimes' : 'required', Rule::enum(UnitDimension::class)],
            'base_unit_id' => ['nullable', 'integer', 'exists:loc_units_of_measure,id'],
            'factor' => ['sometimes', 'numeric', 'gt:0'],
            'precision' => ['sometimes', 'integer', 'between:0,6'],
        ];
    }
}
