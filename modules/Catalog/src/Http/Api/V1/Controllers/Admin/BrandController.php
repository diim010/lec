<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Catalog\Domain\Models\Brand;
use Modules\Catalog\Http\Api\V1\Resources\BrandResource;
use Modules\Core\Http\Api\CrudController;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Brand> */
final class BrandController extends CrudController
{
    protected string $model = Brand::class;

    protected string $resource = BrandResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('is_active')];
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
            'code' => [$required, 'string', 'max:64', 'alpha_dash', Rule::unique('catalog_brands', 'code')->ignore($record)],
            'name' => [$required, 'array'],
            'name.*' => ['nullable', 'string', 'max:150'],
            'slug' => ['sometimes', 'array'],
            'description' => ['sometimes', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
