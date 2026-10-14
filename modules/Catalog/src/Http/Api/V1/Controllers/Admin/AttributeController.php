<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Api\V1\Controllers\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Modules\Catalog\Domain\Enums\AttributeType;
use Modules\Catalog\Domain\Models\Attribute;
use Modules\Catalog\Http\Api\V1\Resources\AttributeResource;
use Modules\Core\Http\Api\CrudController;
use Spatie\QueryBuilder\AllowedFilter;

/** @extends CrudController<Attribute> */
final class AttributeController extends CrudController
{
    protected string $model = Attribute::class;

    protected string $resource = AttributeResource::class;

    protected function filters(): array
    {
        return [AllowedFilter::exact('code'), AllowedFilter::exact('type'), AllowedFilter::exact('is_filterable')];
    }

    protected function sorts(): array
    {
        return ['code', 'sort'];
    }

    protected function defaultSort(): string
    {
        return 'sort';
    }

    protected function includes(): array
    {
        return ['options'];
    }

    protected function rules(?Model $record): array
    {
        return [
            'code' => [$record ? 'prohibited' : 'required', 'string', 'max:64', 'alpha_dash', Rule::unique('catalog_attributes', 'code')],
            'name' => [$record ? 'sometimes' : 'required', 'array'],
            'type' => [$record ? 'sometimes' : 'required', Rule::enum(AttributeType::class)],
            'unit_code' => ['nullable', 'string', 'max:16'],
            'is_translatable' => ['sometimes', 'boolean'],
            'is_filterable' => ['sometimes', 'boolean'],
            'is_searchable' => ['sometimes', 'boolean'],
            'is_comparable' => ['sometimes', 'boolean'],
            'is_visible_on_storefront' => ['sometimes', 'boolean'],
            'validation' => ['sometimes', 'array'],
            'sort' => ['sometimes', 'integer'],
        ];
    }
}
